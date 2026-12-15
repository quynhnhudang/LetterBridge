<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * A failed queued email keeps the recipient's address in its payload, so
 * failed jobs are deleted after a week.
 */

it('schedules pruning of failed jobs older than a week, every day', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => str_contains((string) $event->command, 'queue:prune-failed'));

    expect($event)->not->toBeNull()
        ->and($event?->command)->toContain('--hours=168')
        ->and($event?->expression)->toBe('0 0 * * *');
});

it('deletes failed jobs older than a week and keeps newer ones', function (): void {
    foreach ([8, 6] as $daysAgo) {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'Synthetic',
            'failed_at' => now()->subDays($daysAgo),
        ]);
    }

    $this->artisan('queue:prune-failed', ['--hours' => 168])->assertSuccessful();

    expect(DB::table('failed_jobs')->count())->toBe(1)
        ->and(DB::table('failed_jobs')->value('failed_at'))->toStartWith(now()->subDays(6)->toDateString());
});
