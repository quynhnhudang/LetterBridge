<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_texts', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('document_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('page');
            // How the text was read: the PDF's own text layer, or OCR.
            $table->string('method', 10);
            // Encrypted with the document's file key (ADR 0005), never plain text.
            $table->mediumText('encrypted_text');
            // Runs of two or more letters, used to spot unreadable pages
            // without decrypting. Reveals only how much text a page has.
            $table->unsignedInteger('word_count');
            $table->timestamps();

            $table->unique(['document_id', 'page']);
        });

        Schema::table('documents', function (Blueprint $table): void {
            // A ReadFailure code, set only when the status is failed.
            $table->string('failure_reason', 32)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->dropColumn('failure_reason');
        });

        Schema::dropIfExists('document_texts');
    }
};
