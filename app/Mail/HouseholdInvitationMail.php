<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\HouseholdInvitation;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class HouseholdInvitationMail extends Mailable
{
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
}
