<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Household;

enum HouseholdRole: string
{
    /** A bilingual member who reviews extracted data and manages the household. */
    case Helper = 'helper';

    /** A relative who receives summaries and reminders in their own language. */
    case Member = 'member';

    public function canManageMembers(): bool
    {
        return $this === self::Helper;
    }

    /** Checking what was found in a letter and turning it into a deadline. */
    public function canReviewLetters(): bool
    {
        return $this === self::Helper;
    }

    /** Sending a confirmed letter back to review, to fix what was confirmed. */
    public function canReopenLetters(): bool
    {
        return $this === self::Helper;
    }

    /**
     * Anyone in the household can report a deadline as done (decision D7):
     * whoever paid the bill should be able to say so.
     */
    public function canMarkObligationsDone(): bool
    {
        return true;
    }

    /** Dismissing hides a deadline from everyone, so only Helpers may (decision D7). */
    public function canDismissObligations(): bool
    {
        return $this === self::Helper;
    }
}
