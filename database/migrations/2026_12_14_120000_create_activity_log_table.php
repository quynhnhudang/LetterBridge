<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_log', function (Blueprint $table): void {
            $table->id();
            // No foreign keys on purpose: an audit trail must outlive the
            // households, users and documents it describes.
            $table->uuid('household_id')->index();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 64);
            $table->string('subject_type', 64);
            // Strings, because subjects have UUID or integer IDs.
            $table->string('subject_id', 36);
            $table->json('metadata')->nullable();
            $table->string('ip', 45)->nullable();
            // Append-only: there is no updated_at because rows never change.
            $table->timestamp('created_at')->useCurrent();

            $table->index(['household_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_log');
    }
};
