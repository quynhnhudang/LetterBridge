<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Document;

/**
 * Where a document is in the upload-to-review pipeline. Phase 1 only creates
 * documents as Uploaded; the reading and extraction phases move them on.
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
}
