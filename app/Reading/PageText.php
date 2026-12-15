<?php

declare(strict_types=1);

namespace App\Reading;

use Letterbridge\Domain\Document\TextAmount;

/**
 * The text read from one page, in memory only. It is encrypted before it is stored.
 */
final readonly class PageText
{
    public int $words;

    public function __construct(
        public int $page,
        public ReadMethod $method,
        public string $text,
    ) {
        $this->words = TextAmount::words($text);
    }
}
