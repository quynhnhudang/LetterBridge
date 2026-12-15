<?php

declare(strict_types=1);

namespace App\Review;

use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\SourceSpan;

/**
 * One field as the review page shows it, in memory only. $value fills the
 * box: the proposal on a first review, or what was confirmed last time on a
 * reopened letter (decision D14). $proposed is what the software found.
 */
final readonly class ReviewField
{
    public function __construct(
        public FieldName $field,
        public ?string $value = null,
        public ?string $proposed = null,
        public ?Confidence $confidence = null,
        public ?SourceSpan $source = null,
        public bool $confirmedBefore = false,
    ) {}

    /** On a reopened letter, whether the confirmed value differs from the proposal, so the page shows the proposal as a hint. */
    public function differsFromProposal(): bool
    {
        return $this->confirmedBefore && $this->value !== $this->proposed;
    }
}
