<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Household;
use App\Models\HouseholdInvitation;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Illuminate\Validation\Validator;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/**
 * Authorization happens on the route (->can('manageMembers', 'household')).
 *
 * We only check this household's own members and invitations. Checking
 * whether the email belongs to *another* household would let a Helper probe
 * which addresses have accounts, so that case is handled at acceptance.
 */
final class StoreInvitationRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string|Enum>>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'role' => ['required', Rule::enum(HouseholdRole::class)],
            'language' => ['required', Rule::enum(Language::class)],
            'timezone' => ['required', 'timezone:all'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $household = $this->route('household');

                if (! $household instanceof Household || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $email = $this->string('email')->lower()->toString();

                if ($household->members()->whereRelation('user', 'email', $email)->exists()) {
                    $validator->errors()->add('email', __('This person is already in the household.'));
                }

                // An invitation whose email could not be sent does not count, so the Helper can try again.
                if (HouseholdInvitation::query()->pending()->whereNull('email_failed_at')->whereBelongsTo($household)->where('email', $email)->exists()) {
                    $validator->errors()->add('email', __('This person already has an invitation that has not expired.'));
                }
            },
        ];
    }
}
