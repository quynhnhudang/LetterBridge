<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One set of proposals per document; extracting again replaces it.
        Schema::create('extractions', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('document_id')->unique()->constrained()->cascadeOnDelete();
            // Which rules produced the proposals, so they can be told apart after the rules change.
            $table->string('extractor', 32);
            $table->timestamps();
        });

        Schema::create('extracted_fields', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('extraction_id')->constrained()->cascadeOnDelete();
            $table->string('field', 32);
            // Values come from the letter, so they are encrypted with the
            // document's file key (ADR 0005), as is the Helper's correction.
            $table->text('encrypted_value');
            $table->string('confidence', 10);
            // Where the value was found: page and byte offsets in that page's text.
            $table->unsignedSmallInteger('source_page')->nullable();
            $table->unsignedInteger('source_start')->nullable();
            $table->unsignedInteger('source_end')->nullable();
            $table->string('status', 12);
            $table->text('encrypted_correction')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['extraction_id', 'field']);
        });

        // Who letters come from. The name is stored unencrypted so lists can
        // group and show it: see docs/SECURITY.md, decision D8.
        Schema::create('counterparties', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['household_id', 'name']);
        });

        // A confirmed deadline. Only the fields listed in docs/SECURITY.md
        // (D8) come from the letter, and they are there for sorting and reminders.
        Schema::create('obligations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('document_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('counterparty_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_type', 20);
            // The end of the due day in the household's time zone, in UTC.
            $table->timestamp('due_at')->nullable();
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->string('account_last4', 4)->nullable();
            $table->string('status', 12);
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('status_changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'status', 'due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('obligations');
        Schema::dropIfExists('counterparties');
        Schema::dropIfExists('extracted_fields');
        Schema::dropIfExists('extractions');
    }
};
