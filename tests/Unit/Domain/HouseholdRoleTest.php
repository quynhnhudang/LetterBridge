<?php

declare(strict_types=1);

use Letterbridge\Domain\Household\HouseholdRole;

it('lets only Helpers manage members', function (): void {
    expect(HouseholdRole::Helper->canManageMembers())->toBeTrue()
        ->and(HouseholdRole::Member->canManageMembers())->toBeFalse();
});

it('stores roles as lowercase strings', function (): void {
    expect(HouseholdRole::Helper->value)->toBe('helper')
        ->and(HouseholdRole::Member->value)->toBe('member');
});
