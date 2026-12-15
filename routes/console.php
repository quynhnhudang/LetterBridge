<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Runs in Sail's scheduler container (`schedule:work`); in production, call
// `php artisan schedule:run` every minute from cron.
Schedule::command('reading:prune-workspaces')->hourly();

// Reminders go out at 08:00 in each member's time zone (D15), so at most
// 15 minutes late.
Schedule::command('reminders:send')->everyFifteenMinutes()->withoutOverlapping();

// A job that failed for good keeps its payload, which for a queued email
// includes the recipient's address. Keep failed jobs a week, long enough to
// look into a failure, then delete them.
Schedule::command('queue:prune-failed', ['--hours' => 168])->daily();

// API tokens stop working after 90 days (D24); delete them a day later.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->daily();
