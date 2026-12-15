<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * Where in the letter a proposed value was found: a page and a range of byte
 * offsets in that page's text (start included, end excluded), so the review
 * page can highlight exactly what the proposal is based on.
 */
final readonly class SourceSpan
{
    public function __construct(
        public int $page,
        public int $start,
        public int $end,
    ) {
        if ($page < 1 || $start < 0 || $end <= $start) {
            throw InvalidValue::span();
        }
    }
}
