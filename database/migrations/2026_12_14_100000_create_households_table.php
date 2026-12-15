<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('households', function (Blueprint $table): void {
            // UUIDs, so household IDs in URLs cannot be guessed or counted.
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('timezone', 64);
            $table->boolean('ai_processing_enabled')->default(false);
            $table->timestamps();
        });

        Schema::create('household_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            // One household per user for now (docs/PROGRESS.md, decisions). This also
            // makes the brief's (household_id, user_id) pair unique.
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            // Language and time zone used for this person's summaries and reminders.
            $table->string('language', 5);
            $table->string('timezone', 64);
            $table->timestamps();

            $table->index(['household_id', 'role']);
        });

        Schema::create('household_invitations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('household_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('role', 16);
            $table->string('language', 5);
            $table->string('timezone', 64);
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('expires_at');
            // Set when the invitation is used, so each link works only once.
            $table->timestamp('accepted_at')->nullable();
            $table->timestamps();

            $table->index(['household_id', 'email']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('household_invitations');
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('households');
    }
};
