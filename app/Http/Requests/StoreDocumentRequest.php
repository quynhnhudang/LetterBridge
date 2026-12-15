<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Rules\AllowedDocumentType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Authorization happens on the route (->can('uploadDocuments', 'household')).
 */
final class StoreDocumentRequest extends FormRequest
{
    /**
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'document' => [
                'required',
                'file',
                'max:'.config()->integer('letterbridge.uploads.max_kilobytes'),
                new AllowedDocumentType,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'document.max' => __('The file is larger than 10 MB.'),
            'document.uploaded' => __('The file could not be uploaded. It may be larger than 10 MB.'),
        ];
    }
}
