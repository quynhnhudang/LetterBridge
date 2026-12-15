<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * A letter can be reopened and reviewed again (decision D12), so each review
 * becomes a round of its own: `reviews` holds who confirmed and who reopened,
 * `field_reviews` what the Helper did with each field in that round. The
 * proposals stay in `extracted_fields`, which keeps only what was found.
 *
 * Existing reviews move into round 1 as they are. Corrections are moved
 * without being decrypted: their associated data names the document and the
 * field, not the round, so they still decrypt.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('round');
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at');
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->unique(['document_id', 'round']);
        });

        Schema::create('field_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('review_id')->constrained()->cascadeOnDelete();
            $table->string('field', 32);
            $table->string('status', 12);
            // Encrypted with the document's file key (ADR 0005).
            $table->text('encrypted_correction')->nullable();
            $table->timestamps();

            $table->unique(['review_id', 'field']);
        });

        // A reopened letter can have several deadlines over time: one per round.
        Schema::table('obligations', function (Blueprint $table): void {
            $table->foreignId('review_id')->nullable()->after('document_id')->constrained()->cascadeOnDelete();
            // The foreign key on document_id needs an index of its own once the unique one goes.
            $table->index('document_id');
        });
        Schema::table('obligations', function (Blueprint $table): void {
            $table->dropUnique(['document_id']);
        });

        $this->moveReviewsIntoRoundOne();

        Schema::table('obligations', function (Blueprint $table): void {
            $table->foreignId('review_id')->nullable(false)->change();
        });

        Schema::table('extracted_fields', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['status', 'encrypted_correction', 'reviewed_at']);
        });
    }

    /**
     * Refuses when undoing would lose data: a letter reviewed more than once,
     * or a value the Helper filled in where nothing had been proposed (the old
     * tables kept those as proposals, which cannot be written without the vault).
     */
    public function down(): void
    {
        $reopened = DB::table('reviews')->where('round', '>', 1)->exists();
        $withoutProposal = DB::table('field_reviews')
            ->join('reviews', 'reviews.id', '=', 'field_reviews.review_id')
            ->leftJoin('extractions', 'extractions.document_id', '=', 'reviews.document_id')
            ->leftJoin('extracted_fields', function ($join): void {
                $join->on('extracted_fields.extraction_id', '=', 'extractions.id')
                    ->on('extracted_fields.field', '=', 'field_reviews.field');
            })
            ->whereNull('extracted_fields.id')
            ->exists();

        if ($reopened || $withoutProposal) {
            throw new RuntimeException('This migration cannot be undone without losing review history.');
        }

        Schema::table('extracted_fields', function (Blueprint $table): void {
            $table->string('status', 12)->default('proposed')->after('source_end');
            $table->text('encrypted_correction')->nullable()->after('status');
            $table->foreignId('reviewed_by')->nullable()->after('encrypted_correction')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });

        $decisions = DB::table('field_reviews')
            ->join('reviews', 'reviews.id', '=', 'field_reviews.review_id')
            ->join('extractions', 'extractions.document_id', '=', 'reviews.document_id')
            ->select('extractions.id as extraction_id', 'field_reviews.field', 'field_reviews.status', 'field_reviews.encrypted_correction', 'reviews.confirmed_by', 'reviews.confirmed_at')
            ->get();

        foreach ($decisions as $decision) {
            DB::table('extracted_fields')
                ->where('extraction_id', $decision->extraction_id)
                ->where('field', $decision->field)
                ->update([
                    'status' => $decision->status,
                    'encrypted_correction' => $decision->encrypted_correction,
                    'reviewed_by' => $decision->confirmed_by,
                    'reviewed_at' => $decision->confirmed_at,
                ]);
        }

        Schema::table('obligations', function (Blueprint $table): void {
            $table->unique('document_id');
        });
        Schema::table('obligations', function (Blueprint $table): void {
            $table->dropIndex(['document_id']);
            $table->dropConstrainedForeignId('review_id');
        });

        Schema::dropIfExists('field_reviews');
        Schema::dropIfExists('reviews');
    }

    /**
     * Until now a letter had at most one review, which created its one deadline.
     */
    private function moveReviewsIntoRoundOne(): void
    {
        foreach (DB::table('obligations')->orderBy('created_at')->get() as $obligation) {
            $reviewId = DB::table('reviews')->insertGetId([
                'document_id' => $obligation->document_id,
                'round' => 1,
                'confirmed_by' => $obligation->confirmed_by,
                'confirmed_at' => $obligation->created_at,
                'created_at' => $obligation->created_at,
                'updated_at' => $obligation->created_at,
            ]);

            DB::table('obligations')->where('id', $obligation->id)->update(['review_id' => $reviewId]);

            $fields = DB::table('extracted_fields')
                ->join('extractions', 'extractions.id', '=', 'extracted_fields.extraction_id')
                ->where('extractions.document_id', $obligation->document_id)
                ->where('extracted_fields.status', '!=', 'proposed')
                ->select('extracted_fields.field', 'extracted_fields.status', 'extracted_fields.encrypted_correction', 'extracted_fields.reviewed_at')
                ->get();

            foreach ($fields as $field) {
                DB::table('field_reviews')->insert([
                    'review_id' => $reviewId,
                    'field' => $field->field,
                    'status' => $field->status,
                    'encrypted_correction' => $field->encrypted_correction,
                    'created_at' => $field->reviewed_at ?? $obligation->created_at,
                    'updated_at' => $field->reviewed_at ?? $obligation->created_at,
                ]);
            }
        }
    }
};
