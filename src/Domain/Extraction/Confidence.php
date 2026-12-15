<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * How sure the extractor is about a proposal. A Helper checks every field
 * anyway; this decides which ones are flagged for a closer look.
 */
enum Confidence: string
{
    /** Found next to a clear label, such as "Amount due:". */
    case High = 'high';

    /** Found by a weaker clue, such as a numeric date that could be read two ways. */
    case Medium = 'medium';

    /** A guess, such as a date with no year or the first line taken as the sender. */
    case Low = 'low';

    public function needsReview(): bool
    {
        return $this !== self::High;
    }
}
