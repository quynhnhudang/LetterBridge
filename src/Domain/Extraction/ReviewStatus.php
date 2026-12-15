<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * What the Helper did with a proposed field.
 */
enum ReviewStatus: string
{
    /** Not checked yet. */
    case Proposed = 'proposed';

    /** The Helper confirmed the proposed value as it was. */
    case Accepted = 'accepted';

    /** The Helper replaced the proposed value with the right one. */
    case Corrected = 'corrected';
}
