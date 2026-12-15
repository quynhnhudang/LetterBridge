<?php

declare(strict_types=1);

use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Household\LastHelperRequired;
use Letterbridge\Domain\Household\MembershipRules;

describe('removing a member', function (): void {
    it('refuses to remove the last Helper', function (int $helperCount): void {
        MembershipRules::ensureCanRemove(HouseholdRole::Helper, $helperCount);
    })->with([1, 0])->throws(LastHelperRequired::class);

    it('allows removing a Helper when another Helper remains', function (): void {
        MembershipRules::ensureCanRemove(HouseholdRole::Helper, 2);
    })->throwsNoExceptions();

    it('allows removing a Member even when there is a single Helper', function (): void {
        MembershipRules::ensureCanRemove(HouseholdRole::Member, 1);
    })->throwsNoExceptions();
});

describe('changing a role', function (): void {
    it('refuses to turn the last Helper into a Member', function (): void {
        MembershipRules::ensureCanChangeRole(HouseholdRole::Helper, HouseholdRole::Member, 1);
    })->throws(LastHelperRequired::class);

    it('allows turning a Helper into a Member when another Helper remains', function (): void {
        MembershipRules::ensureCanChangeRole(HouseholdRole::Helper, HouseholdRole::Member, 2);
    })->throwsNoExceptions();

    it('always allows promoting a Member to Helper', function (): void {
        MembershipRules::ensureCanChangeRole(HouseholdRole::Member, HouseholdRole::Helper, 1);
    })->throwsNoExceptions();

    it('treats keeping the same role as a no-op', function (HouseholdRole $role): void {
        MembershipRules::ensureCanChangeRole($role, $role, 1);
    })->with(HouseholdRole::cases())->throwsNoExceptions();
});
