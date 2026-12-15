<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * What the Helper did with a field in one round of review, compared with
 * what the software first proposed.
 */
enum ReviewStatus: string
{
    /** The Helper confirmed the proposed value as it was. */
    case Accepted = 'accepted';

    /** The Helper replaced the proposed value, or filled in a field nothing was proposed for. */
    case Corrected = 'corrected';
}
