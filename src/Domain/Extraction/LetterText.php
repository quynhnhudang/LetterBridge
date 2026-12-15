<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

/**
 * The text of a letter, page by page, as the extractor sees it.
 */
final readonly class LetterText
{
    /**
     * @param  array<int, string>  $pages  keyed by page number, starting at 1, in order
     */
    public function __construct(public array $pages)
    {
        if ($pages !== [] && array_keys($pages) !== range(1, count($pages))) {
            throw InvalidValue::page();
        }
    }
}
