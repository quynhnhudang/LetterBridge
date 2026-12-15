<?php

declare(strict_types=1);

namespace App\Translation;

use Letterbridge\Domain\Extraction\DocumentType;

/**
 * Translated names for domain values, so pages and emails name them the same way.
 */
final class Labels
{
    public static function documentType(DocumentType $type): string
    {
        return match ($type) {
            DocumentType::Bill => __('Bill'),
            DocumentType::Insurance => __('Insurance'),
            DocumentType::School => __('School'),
            DocumentType::Appointment => __('Appointment'),
            DocumentType::Government => __('Government'),
            DocumentType::Other => __('Something else'),
        };
    }
}
