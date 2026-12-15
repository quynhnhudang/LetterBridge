<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Obligation;
use App\Translation\Labels;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Letterbridge\Domain\Reminder\ReminderKind;

/**
 * A minimal reminder (decision D17): the kind of letter, the due date and a
 * link. Never the sender, the amount or anything from the letter's text,
 * because email leaves our encrypted storage. Sent by the SendReminder job,
 * in the member's language, so it is not queued itself.
 */
final class DeadlineReminderMail extends Mailable
{
    public function __construct(
        public readonly Obligation $obligation,
        public readonly ReminderKind $kind,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Reminder: a deadline on :date', ['date' => $this->dueDate()]));
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.deadline-reminder',
            with: [
                'heading' => $this->kind === ReminderKind::OneDayBefore ? __('A deadline is tomorrow') : __('A deadline is in 7 days'),
                'dueDate' => $this->dueDate(),
                'type' => Labels::documentType($this->obligation->document_type),
                'householdName' => $this->obligation->household->name,
                'url' => route('households.obligations.index', $this->obligation->household_id),
            ],
        );
    }

    /** The due day as the household confirmed it, in the reader's language. */
    private function dueDate(): string
    {
        return (string) $this->obligation->due_at?->timezone($this->obligation->household->timezone)->isoFormat('LL');
    }
}
