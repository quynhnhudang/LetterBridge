<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Api\TokenAbility;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

/**
 * A new API token for the signed-in person. Only household members can use
 * the API, so only they may create tokens (D24).
 */
final class StoreApiTokenRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User && $user->membership()->exists();
    }

    /**
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'abilities' => ['required', 'array', 'min:1'],
            'abilities.*' => ['distinct', Rule::enum(TokenAbility::class)],
        ];
    }

    /**
     * @return list<string>
     */
    public function abilities(): array
    {
        return array_values(array_map(
            fn (mixed $ability): string => TokenAbility::from((string) $ability)->value,
            (array) $this->validated('abilities'),
        ));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'abilities.required' => __('Choose at least one thing this token may do.'),
        ];
    }
}
