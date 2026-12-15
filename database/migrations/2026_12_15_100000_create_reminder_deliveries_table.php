<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Every member gets reminders unless a Helper turns them off (D16).
        Schema::table('household_members', function (Blueprint $table): void {
            $table->boolean('reminders_enabled')->default(true)->after('timezone');
        });

        // One row per reminder claimed for sending. The unique index makes a
        // second run of the scheduler, or two at once, unable to send twice.
        Schema::create('reminder_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('obligation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('household_member_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->timestamp('scheduled_for');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['obligation_id', 'household_member_id', 'kind'], 'reminder_deliveries_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reminder_deliveries');

        Schema::table('household_members', function (Blueprint $table): void {
            $table->dropColumn('reminders_enabled');
        });
    }
};
