<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/**
 * @extends Factory<HouseholdInvitation>
 */
final class HouseholdInvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'email' => 'invitee'.fake()->unique()->numberBetween(1000, 999999).'@example.test',
            'role' => HouseholdRole::Member,
            'language' => Language::Vietnamese,
            'timezone' => 'America/Los_Angeles',
            'invited_by' => User::factory(),
            'expires_at' => now()->addDays(HouseholdInvitation::VALID_FOR_DAYS),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn (): array => ['expires_at' => now()->subMinute()]);
    }

    public function accepted(): static
    {
        return $this->state(fn (): array => ['accepted_at' => now()->subDay()]);
    }
}
