<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * The activity log is append-only (ADR 0010). The application refuses changes
 * through Eloquent; these triggers refuse them for every other query too, such
 * as DB::table('activity_log')->update(). Triggers do not fire for TRUNCATE,
 * which only database privileges can prevent.
 *
 * With binary logging on, creating a trigger needs SUPER or
 * log_bin_trust_function_creators=1 (compose.yaml).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER activity_log_refuse_update BEFORE UPDATE ON activity_log FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log is append-only: updates are not allowed'
            SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER activity_log_refuse_delete BEFORE DELETE ON activity_log FOR EACH ROW
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_log is append-only: deletes are not allowed'
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_refuse_update');
        DB::unprepared('DROP TRIGGER IF EXISTS activity_log_refuse_delete');
    }
};
