<?php

declare(strict_types=1);

use App\Models\Household;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Letterbridge\Domain\Household\HouseholdRole;
use Tests\TestCase;

/*
 * Feature tests boot Laravel and get a fresh database for every test.
 * Unit tests under tests/Unit run as plain PHP, which is how we prove
 * that the domain core does not depend on the framework.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

/**
 * Creates a household with one person in it and returns both.
 *
 * @return array{0: Household, 1: User}
 */
function householdWith(HouseholdRole $role = HouseholdRole::Helper): array
{
    $user = User::factory()->create();
    $household = Household::factory()->withMember($user, $role)->create();

    return [$household, $user];
}

function addToHousehold(Household $household, HouseholdRole $role = HouseholdRole::Member): User
{
    $user = User::factory()->create();
    $household->members()->create([
        'user_id' => $user->id,
        'role' => $role,
        'language' => $user->locale,
        'timezone' => $household->timezone,
    ]);

    return $user;
}
