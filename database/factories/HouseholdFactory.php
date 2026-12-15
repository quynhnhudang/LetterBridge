<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Household;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Letterbridge\Domain\Household\HouseholdRole;

/**
 * @extends Factory<Household>
 */
final class HouseholdFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Test Household '.fake()->unique()->numberBetween(1000, 999999),
            'timezone' => 'America/New_York',
        ];
    }

    /**
     * Adds a household member for an existing or new user.
     */
    public function withMember(?User $user = null, HouseholdRole $role = HouseholdRole::Member): static
    {
        return $this->afterCreating(function (Household $household) use ($user, $role): void {
            HouseholdMember::factory()
                ->for($household)
                ->for($user ?? User::factory())
                ->create(['role' => $role]);
        });
    }

    public function withHelper(?User $user = null): static
    {
        return $this->withMember($user, HouseholdRole::Helper);
    }
}
