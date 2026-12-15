<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Obligation;

/**
 * Where a deadline stands. An open deadline is either done (someone dealt
 * with it) or dismissed (a Helper decided it needs no action). Both are final.
 */
enum ObligationStatus: string
{
    case Open = 'open';
    case Done = 'done';
    case Dismissed = 'dismissed';

    public function canTransitionTo(self $next): bool
    {
        return $this === self::Open && $next !== self::Open;
    }
}
