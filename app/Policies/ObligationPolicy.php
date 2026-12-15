<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Obligation;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Decision D7: any member may mark a deadline done; only Helpers may dismiss
 * one. Outsiders get 404, as if it did not exist.
 */
final class ObligationPolicy
{
    public function markDone(User $user, Obligation $obligation): Response
    {
        $role = $obligation->household->memberFor($user)?->role;

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $role->canMarkObligationsDone() ? Response::allow() : Response::deny();
    }

    public function dismiss(User $user, Obligation $obligation): Response
    {
        $role = $obligation->household->memberFor($user)?->role;

        if ($role === null) {
            return Response::denyAsNotFound();
        }

        return $role->canDismissObligations() ? Response::allow() : Response::deny();
    }
}
