<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Household;

/**
 * Rules for changing who belongs to a household. Only Helpers can manage
 * membership, so a household with no Helper could never be managed again.
 */
final class MembershipRules
{
    /**
     * @throws LastHelperRequired
     */
    public static function ensureCanRemove(HouseholdRole $role, int $helperCount): void
    {
        if ($role === HouseholdRole::Helper && $helperCount <= 1) {
            throw LastHelperRequired::forRemoval();
        }
    }

    /**
     * @throws LastHelperRequired
     */
    public static function ensureCanChangeRole(HouseholdRole $from, HouseholdRole $to, int $helperCount): void
    {
        if ($from === HouseholdRole::Helper && $to === HouseholdRole::Member && $helperCount <= 1) {
            throw LastHelperRequired::forDemotion();
        }
    }
}
