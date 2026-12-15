<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Set when the queued invitation email failed for good (decision D26),
        // so the household page can say so instead of "waiting to join" forever.
        Schema::table('household_invitations', function (Blueprint $table): void {
            $table->timestamp('email_failed_at')->nullable()->after('accepted_at');
        });
    }

    public function down(): void
    {
        Schema::table('household_invitations', function (Blueprint $table): void {
            $table->dropColumn('email_failed_at');
        });
    }
};
