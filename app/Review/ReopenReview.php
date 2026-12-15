<?php

declare(strict_types=1);

namespace App\Review;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\User;
use App\Obligations\ChangeObligationStatus;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * Sends a confirmed letter back to review, so a Helper can fix what was
 * confirmed. In one transaction: mark the last round as reopened, dismiss
 * its deadline if it is still open (a done one stays done), move the letter
 * to "needs review", and log it. Earlier rounds stay as they were.
 */
final readonly class ReopenReview
{
    public function __construct(
        private ChangeObligationStatus $changeObligationStatus,
        private ActivityLogger $activity,
    ) {}

    /**
     * Returns false, changing nothing, when the letter is not confirmed (for
     * example after a double click on "Reopen").
     */
    public function handle(Document $document, User $helper): bool
    {
        return DB::transaction(function () use ($document, $helper): bool {
            // Lock the row, so a reopen and a confirmation cannot overlap.
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->first();

            if ($locked?->status !== DocumentStatus::Confirmed) {
                return false;
            }

            $review = $locked->latestReview;
            $review?->update(['reopened_by' => $helper->id, 'reopened_at' => now()]);

            $obligation = $locked->obligation;
            $dismissed = $obligation?->status === ObligationStatus::Open
                && $this->changeObligationStatus->handle($obligation, ObligationStatus::Dismissed, $helper);

            $locked->transitionTo(DocumentStatus::NeedsReview);

            $this->activity->record(ActivityAction::DocumentReopened, $locked->household_id, $locked, [
                'round' => $review?->round,
                'obligation_dismissed' => $dismissed,
            ]);

            return true;
        });
    }
}
