<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * One fact the extractor proposes. The value is normalized: an amount as
 * "1234.56", a date as "2026-12-22", a document type as its enum value, and
 * other fields as the text found.
 */
final readonly class ProposedField
{
    public function __construct(
        public FieldName $field,
        public string $value,
        public Confidence $confidence,
        public ?SourceSpan $source = null,
    ) {}
}
