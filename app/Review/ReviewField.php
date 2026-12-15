<?php

declare(strict_types=1);

namespace App\Review;

use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\SourceSpan;

/**
 * One field as the review page shows it: the decrypted proposal, if there
 * was one. In memory only.
 */
final readonly class ReviewField
{
    public function __construct(
        public FieldName $field,
        public ?string $value = null,
        public ?Confidence $confidence = null,
        public ?SourceSpan $source = null,
    ) {}
}
