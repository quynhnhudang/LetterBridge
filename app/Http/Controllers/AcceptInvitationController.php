<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * Both routes sit behind the "signed" middleware, so the invitation ID in
 * the URL cannot be swapped and the link stops working when it expires.
 */
final class AcceptInvitationController extends Controller
{
    public function show(Request $request, HouseholdInvitation $invitation): Response
    {
        $user = $request->user();
        $state = $this->stateFor($invitation, $user instanceof User ? $user : null);

        // Bring people back to this link after they log in, register or verify their email.
        if ($state === 'guest' || $state === 'unverified') {
            $request->session()->put('url.intended', $request->fullUrl());
        }

        return response()->view('invitations.show', [
            'invitation' => $invitation,
            'state' => $state,
            'acceptUrl' => $request->fullUrl(),
        ], match ($state) {
            'unavailable' => 410,
            'wrong-account' => 403,
            'already-member' => 409,
            default => 200,
        });
    }

    public function store(HouseholdInvitation $invitation, ActivityLogger $activity, #[CurrentUser] User $user): RedirectResponse
    {
        try {
            return $this->accept($invitation, $activity, $user);
        } catch (UniqueConstraintViolationException) {
            // A second request gave this user a household after the check in
            // accept() ran, and the unique household_members.user_id index
            // refused this one. Answer as that check does instead of a server error.
            abort(403);
        }
    }

    private function accept(HouseholdInvitation $invitation, ActivityLogger $activity, User $user): RedirectResponse
    {
        return DB::transaction(function () use ($invitation, $activity, $user): RedirectResponse {
            // Lock the row so two clicks at once cannot both use the invitation.
            $invitation = HouseholdInvitation::query()->lockForUpdate()->findOrFail($invitation->id);

            abort_unless($this->stateFor($invitation, $user) === 'ready', 403);

            $member = HouseholdMember::create([
                'household_id' => $invitation->household_id,
                'user_id' => $user->id,
                'role' => $invitation->role,
                'language' => $invitation->language,
                'timezone' => $invitation->timezone,
            ]);

            $invitation->forceFill(['accepted_at' => now()])->save();

            $activity->record(ActivityAction::MemberJoined, $invitation->household_id, $member, [
                'role' => $member->role->value,
                'invitation_id' => $invitation->id,
            ]);

            return redirect()
                ->route('households.show', $invitation->household_id)
                ->with('status', __('Welcome to :household.', ['household' => $invitation->household->name]));
        });
    }

    /**
     * @return 'unavailable'|'guest'|'unverified'|'wrong-account'|'already-member'|'ready'
     */
    private function stateFor(HouseholdInvitation $invitation, ?User $user): string
    {
        return match (true) {
            ! $invitation->isPending() => 'unavailable',
            $user === null => 'guest',
            ! $user->hasVerifiedEmail() => 'unverified',
            ! $invitation->isFor($user) => 'wrong-account',
            $user->membership()->exists() => 'already-member',
            default => 'ready',
        };
    }
}
