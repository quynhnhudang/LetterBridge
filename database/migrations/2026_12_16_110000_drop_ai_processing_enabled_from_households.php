<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Phase 4 (AI processing) was skipped on purpose, so nothing reads this
        // switch. See "Later" in docs/PROGRESS.md.
        Schema::table('households', function (Blueprint $table): void {
            $table->dropColumn('ai_processing_enabled');
        });
    }

    public function down(): void
    {
        Schema::table('households', function (Blueprint $table): void {
            $table->boolean('ai_processing_enabled')->default(false)->after('timezone');
        });
    }
};
