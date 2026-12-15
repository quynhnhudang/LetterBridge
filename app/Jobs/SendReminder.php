<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Mail\DeadlineReminderMail;
use App\Models\ReminderDelivery;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Letterbridge\Domain\Obligation\ObligationStatus;
use Letterbridge\Domain\Reminder\ReminderSchedule;
use Throwable;

/**
 * Sends one claimed reminder. Everything is checked again at sending time:
 * the deadline may have been marked done or dismissed, reminders turned off,
 * or the queue may have been down too long (D18). The queued job holds only
 * the delivery's ID, never an email address.
 */
#[Tries(3)]
#[Backoff(60, 300)]
#[DeleteWhenMissingModels]
final class SendReminder implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly ReminderDelivery $delivery) {}

    public function handle(ReminderSchedule $schedule): void
    {
        $delivery = $this->delivery->load(['obligation.household', 'member.user']);
        $member = $delivery->member;

        if ($delivery->sent_at !== null
            || $delivery->obligation->status !== ObligationStatus::Open
            || ! $member->reminders_enabled
            || ! $schedule->isDue($delivery->scheduled_for->toDateTimeImmutable(), now()->toDateTimeImmutable())) {
            return;
        }

        Mail::to($member->user->email)
            ->locale($member->language->value)
            ->send(new DeadlineReminderMail($delivery->obligation, $delivery->kind));

        $delivery->update(['sent_at' => now()]);
    }

    /** The log gets only the delivery's ID and the exception's class. */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Sending a reminder failed.', [
            'reminder_delivery_id' => $this->delivery->id,
            'exception' => $exception === null ? null : $exception::class,
        ]);
    }
}
