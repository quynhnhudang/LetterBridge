<?php

declare(strict_types=1);

namespace App\Obligations;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * Marks a deadline done or dismissed, and logs who did it, in one
 * transaction. The update only applies if the status is still the one we
 * read, so two people pressing buttons at once cannot both change it.
 */
final readonly class ChangeObligationStatus
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * Returns false, changing nothing, when the deadline cannot move to
     * $to (for example, it was already marked done).
     */
    public function handle(Obligation $obligation, ObligationStatus $to, User $actor): bool
    {
        if (! $obligation->status->canTransitionTo($to)) {
            return false;
        }

        $action = $to === ObligationStatus::Done ? ActivityAction::ObligationDone : ActivityAction::ObligationDismissed;

        return DB::transaction(function () use ($obligation, $to, $actor, $action): bool {
            $changed = Obligation::query()
                ->whereKey($obligation->id)
                ->where('status', $obligation->status)
                ->update([
                    'status' => $to,
                    'status_changed_by' => $actor->id,
                    'status_changed_at' => now(),
                ]);

            if ($changed === 0) {
                return false;
            }

            $this->activity->record($action, $obligation->household_id, $obligation);

            return true;
        });
    }
}
