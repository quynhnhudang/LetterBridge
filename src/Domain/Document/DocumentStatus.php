<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Document;

/**
 * Where a document is in the upload-to-review pipeline:
 *
 *   uploaded → reading → extracting → needs_review → confirmed
 *
 * Any step before review can end in failed instead. A failed document goes
 * back to uploaded only when a Helper tries again, and only if its failure
 * reason allows that (canRetry()). A confirmed document goes back to
 * needs_review only when a Helper reopens it to fix what was confirmed. The background jobs
 * check canTransitionTo() before every change, so a retried or duplicated
 * job can never move a document backwards.
 *
 * There is deliberately no "duplicate" status: a duplicate upload is rejected
 * before a row is created (see docs/PROGRESS.md, decisions).
 */
enum DocumentStatus: string
{
    case Uploaded = 'uploaded';
    case Reading = 'reading';
    case Extracting = 'extracting';
    case NeedsReview = 'needs_review';
    case Confirmed = 'confirmed';
    case Failed = 'failed';

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, match ($this) {
            self::Uploaded => [self::Reading, self::Failed],
            self::Reading => [self::Extracting, self::Failed],
            self::Extracting => [self::NeedsReview, self::Failed],
            self::NeedsReview => [self::Confirmed],
            self::Failed => [self::Uploaded],
            self::Confirmed => [self::NeedsReview],
        }, strict: true);
    }

    /**
     * Whether a person may send a failed document to be read again. Only a
     * failure on our side qualifies: reading the same file again cannot fix
     * an unreadable photo or a file with too many pages.
     */
    public function canRetry(?ReadFailure $reason): bool
    {
        return $this === self::Failed && $reason?->allowsRetry() === true;
    }

    /**
     * True while the software is still working on the document, so a person
     * waiting for it should keep checking. False once it is waiting for a
     * person, confirmed, or failed.
     */
    public function isBeingProcessed(): bool
    {
        return in_array($this, [self::Uploaded, self::Reading, self::Extracting], strict: true);
    }
}
