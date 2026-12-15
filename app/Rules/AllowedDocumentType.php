<?php

declare(strict_types=1);

namespace App\Rules;

use App\Uploads\FileType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

final class AllowedDocumentType implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $path = $value instanceof UploadedFile ? $value->getRealPath() : false;

        if ($path === false || FileType::detect($path) === null) {
            $fail(__('Upload a PDF, JPEG or PNG file.'));
        }
    }
}
