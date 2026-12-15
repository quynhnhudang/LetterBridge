<?php

declare(strict_types=1);

namespace App\Reading;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Jobs\ReadDocument;
use App\Models\Document;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Document\DocumentStatus;

/**
 * Sends a document that failed on our side back to be read again.
 */
final readonly class RetryReading
{
    public function __construct(private ActivityLogger $activity) {}

    /**
     * Returns false, changing nothing, when the document cannot be retried:
     * it failed for a reason a retry cannot fix, or it is no longer failed
     * (for example after a double click on "Try again").
     */
    public function handle(Document $document): bool
    {
        $reason = $document->failure_reason;

        if (! $document->status->canRetry($reason)) {
            return false;
        }

        $retried = DB::transaction(function () use ($document, $reason): bool {
            if (! $document->transitionTo(DocumentStatus::Uploaded, ['failure_reason' => null])) {
                return false;
            }

            $this->activity->record(ActivityAction::DocumentReadRetried, $document->household_id, $document, [
                'previous_reason' => $reason?->value,
            ]);

            return true;
        });

        if ($retried) {
            // Queued only now that the change is committed, as after an upload.
            ReadDocument::dispatch($document);
        }

        return $retried;
    }
}
