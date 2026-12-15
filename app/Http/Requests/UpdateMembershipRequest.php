<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/**
 * Authorization happens on the route (->can('manageMembers', 'household')).
 */
final class UpdateMembershipRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string|Enum>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', Rule::enum(HouseholdRole::class)],
            'language' => ['required', Rule::enum(Language::class)],
            'timezone' => ['required', 'timezone:all'],
            'reminders_enabled' => ['sometimes', 'boolean'],
        ];
    }
}
