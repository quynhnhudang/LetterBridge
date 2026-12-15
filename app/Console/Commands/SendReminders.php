<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendReminder;
use App\Models\HouseholdMember;
use App\Models\Obligation;
use App\Models\ReminderDelivery;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Obligation\ObligationStatus;
use Letterbridge\Domain\Reminder\ReminderKind;
use Letterbridge\Domain\Reminder\ReminderSchedule;

/**
 * Runs every 15 minutes from the scheduler. For each open deadline due in
 * the coming days, and each member with reminders on, it claims every
 * reminder that is due now (one row each, unique) and queues it. Claiming
 * and queuing happen in one transaction: with the database queue, both rows
 * are saved together or not at all.
 */
#[Signature('reminders:send')]
#[Description('Queue the deadline reminders that are due now')]
final class SendReminders extends Command
{
    /** The furthest ahead a reminder goes out, plus a day of margin. */
    private const int LOOK_AHEAD_DAYS = 9;

    public function handle(ReminderSchedule $schedule): int
    {
        $now = now();
        $queued = 0;

        $obligations = Obligation::query()
            ->where('status', ObligationStatus::Open)
            ->whereBetween('due_at', [$now, $now->copy()->addDays(self::LOOK_AHEAD_DAYS)])
            ->with(['household.members' => fn ($query) => $query->where('reminders_enabled', true)])
            ->lazyById(100);

        foreach ($obligations as $obligation) {
            $dueDay = $obligation->due_at?->timezone($obligation->household->timezone)->format('Y-m-d');

            if ($dueDay === null) {
                continue;
            }

            foreach ($obligation->household->members as $member) {
                foreach (ReminderKind::cases() as $kind) {
                    $sendAt = $schedule->sendAt($dueDay, $kind, $member->timezone);

                    if ($schedule->isDue($sendAt, $now->toDateTimeImmutable()) && $this->claim($obligation, $member, $kind, $sendAt)) {
                        $queued++;
                    }
                }
            }
        }

        $this->info("Queued {$queued} reminder(s).");

        return self::SUCCESS;
    }

    /** Returns false when this reminder was already claimed, by this run or another. */
    private function claim(Obligation $obligation, HouseholdMember $member, ReminderKind $kind, \DateTimeImmutable $sendAt): bool
    {
        $key = ['obligation_id' => $obligation->id, 'household_member_id' => $member->id, 'kind' => $kind];

        if (ReminderDelivery::query()->where($key)->exists()) {
            return false;
        }

        return DB::transaction(function () use ($key, $sendAt): bool {
            $delivery = ReminderDelivery::query()->createOrFirst($key, ['scheduled_for' => $sendAt]);

            if (! $delivery->wasRecentlyCreated) {
                return false;
            }

            SendReminder::dispatch($delivery);

            return true;
        });
    }
}
