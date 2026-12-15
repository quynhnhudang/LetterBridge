<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * Which deadlines to list. Authorization happens on the route
 * (->can('view', 'household')).
 */
final class ListObligationsRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::enum(ObligationStatus::class)],
        ];
    }

    public function status(): ObligationStatus
    {
        return $this->enum('status', ObligationStatus::class) ?? ObligationStatus::Open;
    }
}
