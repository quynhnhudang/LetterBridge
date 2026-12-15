<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Household;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Tenant isolation lives here. Anyone outside a household gets a 404, never a
 * 403, so the response does not even confirm that the household exists.
 */
final class HouseholdPolicy
{
    public function create(User $user): Response
    {
        return $user->membership()->exists()
            ? Response::deny(__('You already belong to a household.'))
            : Response::allow();
    }

    public function view(User $user, Household $household): Response
    {
        return $household->hasMember($user) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Any member can upload, so a parent can photograph a letter themselves.
     */
    public function uploadDocuments(User $user, Household $household): Response
    {
        return $this->view($user, $household);
    }

    /**
     * The activity page shows what everyone in the household did, so only Helpers see it.
     */
    public function viewActivity(User $user, Household $household): Response
    {
        if (! $household->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $household->hasHelper($user)
            ? Response::allow()
            : Response::deny(__('Only Helpers can see the household\'s activity.'));
    }

    public function manageMembers(User $user, Household $household): Response
    {
        if (! $household->hasMember($user)) {
            return Response::denyAsNotFound();
        }

        return $household->hasHelper($user)
            ? Response::allow()
            : Response::deny(__('Only Helpers can manage the people in a household.'));
    }
}
