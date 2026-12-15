<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\HouseholdInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sent from the queue, so a mail server that is down means a retry, not an
 * error page for the Helper (R5). SerializesModels keeps only the
 * invitation's ID in the queued job.
 */
#[Tries(3)]
#[Backoff(60, 300)]
final class HouseholdInvitationMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    public function __construct(public readonly HouseholdInvitation $invitation) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: __('You are invited to join :household on Letterbridge', [
                'household' => $this->invitation->household->name,
            ]),
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.household-invitation',
            with: [
                'householdName' => $this->invitation->household->name,
                'inviterName' => $this->invitation->inviter->name,
                'role' => __($this->invitation->role->name),
                'url' => $this->invitation->signedUrl(),
                'expiresAt' => $this->invitation->expires_at,
            ],
        );
    }

    /**
     * After the last attempt: mark the invitation so the household page says
     * the email could not be sent (D26). The log gets only the invitation ID
     * and the exception's class, never the email address.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Sending an invitation email failed.', [
            'invitation_id' => $this->invitation->id,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        HouseholdInvitation::query()->whereKey($this->invitation->id)->update(['email_failed_at' => now()]);
    }
}
