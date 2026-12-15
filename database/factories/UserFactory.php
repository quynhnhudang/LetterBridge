<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Letterbridge\Domain\Language;

/**
 * Synthetic data only: names are obviously fictional and every email address
 * uses a reserved example domain.
 *
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /**
     * Hashing is slow, so the factory hashes the shared test password once.
     */
    private static ?string $password = null;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = fake()->unique()->numberBetween(1000, 999999);

        return [
            'name' => "Test Person {$number}",
            'email' => "person{$number}@example.test",
            'email_verified_at' => now(),
            'locale' => Language::English,
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => ['email_verified_at' => null]);
    }
}
