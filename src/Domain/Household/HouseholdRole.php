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
}
