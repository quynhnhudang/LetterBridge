<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            // Encrypted with Laravel's "encrypted" cast: file names like
            // "IRS_notice.pdf" can say a lot. Ciphertext is longer than 255 characters.
            $table->text('original_name');
            $table->string('mime', 64);
            $table->unsignedInteger('size_bytes');
            // SHA-256 of the bytes as uploaded, before any re-encoding.
            $table->char('sha256', 64);
            $table->string('vault_path');
            $table->string('wrapped_key');
            $table->string('status', 20);
            $table->unsignedSmallInteger('page_count')->nullable();
            $table->timestamps();

            $table->unique(['household_id', 'sha256']);
            $table->index(['household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('documents');
    }
};
