<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMembershipRequest;
use App\Models\Household;
use App\Models\HouseholdMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Household\LastHelperRequired;
use Letterbridge\Domain\Household\MembershipRules;
use Letterbridge\Domain\Language;

/**
 * {member} is bound with scoped bindings, so a member ID from another
 * household is a 404 before any of this code runs.
 */
final class MembershipController extends Controller
{
    public function edit(Household $household, HouseholdMember $member): View
    {
        return view('members.edit', [
            'household' => $household,
            'member' => $member->load('user'),
            'roles' => HouseholdRole::cases(),
            'languages' => Language::cases(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }

    public function update(UpdateMembershipRequest $request, Household $household, HouseholdMember $member): RedirectResponse
    {
        $newRole = HouseholdRole::from($request->string('role')->toString());

        try {
            DB::transaction(function () use ($request, $household, $member, $newRole): void {
                MembershipRules::ensureCanChangeRole($member->role, $newRole, $this->lockedHelperCount($household));

                $member->update($request->validated());
            });
        } catch (LastHelperRequired $e) {
            return back()->withErrors(['role' => __($e->getMessage())]);
        }

        return redirect()
            ->route('households.show', $household)
            ->with('status', __('Saved changes for :name.', ['name' => $member->user->name]));
    }

    public function destroy(Household $household, HouseholdMember $member): RedirectResponse
    {
        try {
            DB::transaction(function () use ($household, $member): void {
                MembershipRules::ensureCanRemove($member->role, $this->lockedHelperCount($household));

                $member->delete();
            });
        } catch (LastHelperRequired $e) {
            return back()->withErrors(['member' => __($e->getMessage())]);
        }

        return redirect()
            ->route('dashboard')
            ->with('status', __(':name was removed from the household.', ['name' => $member->user->name]));
    }

    /**
     * Counting with FOR UPDATE locks the Helper rows until the transaction ends,
     * so two Helpers cannot demote or remove each other at the same moment.
     */
    private function lockedHelperCount(Household $household): int
    {
        return $household->members()
            ->where('role', HouseholdRole::Helper)
            ->lockForUpdate()
            ->count();
    }
}
