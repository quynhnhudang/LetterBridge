<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\MoneyAmount;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;
use Letterbridge\Domain\Extraction\DocumentType;

/**
 * The Helper's checked values for a letter. Authorization happens on the
 * route (->can('review', 'document')).
 */
final class ConfirmReviewRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|Enum|string>>
     */
    public function rules(): array
    {
        return [
            'document_type' => ['required', new Enum(DocumentType::class)],
            'counterparty' => ['required', 'string', 'max:255'],
            'amount' => ['nullable', 'string', new MoneyAmount],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'account_reference' => ['nullable', 'string', 'max:64'],
            'action_required' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document_type.required' => __('Choose what kind of letter this is.'),
            'counterparty.required' => __('Enter who sent the letter.'),
            'due_date.date_format' => __('Enter the date as year, month and day.'),
        ];
    }
}
