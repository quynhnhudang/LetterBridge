<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Http\Requests\StoreInvitationRequest;
use App\Mail\HouseholdInvitationMail;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class InvitationController extends Controller
{
    public function store(StoreInvitationRequest $request, Household $household, ActivityLogger $activity, #[CurrentUser] User $user): RedirectResponse
    {
        $invitation = DB::transaction(function () use ($request, $household, $activity, $user): HouseholdInvitation {
            $invitation = $household->invitations()->create([
                ...$request->validated(),
                'email' => $request->string('email')->lower()->toString(),
                'invited_by' => $user->id,
                'expires_at' => now()->addDays(HouseholdInvitation::VALID_FOR_DAYS),
            ]);

            // The invitee's email address is personal data, so it stays out of the log.
            $activity->record(ActivityAction::MemberInvited, $household->id, $invitation, [
                'role' => $invitation->role->value,
            ]);

            return $invitation;
        });

        // Written in the invitee's language, since that is who reads it. The
        // mail is queued: a failure is retried, and marked on the invitation.
        Mail::to($invitation->email)
            ->locale($invitation->language->value)
            ->send(new HouseholdInvitationMail($invitation));

        return redirect()
            ->route('households.show', $household)
            ->with('status', __('Sending an invitation to :email.', ['email' => $invitation->email]));
    }
}
