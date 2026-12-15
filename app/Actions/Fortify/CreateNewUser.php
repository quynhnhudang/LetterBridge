<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Letterbridge\Domain\Language;

final class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Fortify calls this from its registration controller with the raw form input.
     *
     * @param  array<string, string>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'locale' => ['required', Rule::enum(Language::class)],
            'password' => $this->passwordRules(),
        ])->validate();

        // The "hashed" cast on User::$password hashes the value when it is set.
        return User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'locale' => Language::from($validated['locale']),
            'password' => $validated['password'],
        ]);
    }
}
