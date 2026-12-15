<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Document;

/**
 * Measures how much real text a page or document has, to tell a letter that
 * was read from a blank page or a photo the reading tools could not make out.
 *
 * It counts words: runs of two or more letters. Punctuation, digits and
 * single stray letters, which is what OCR tends to produce from noise, do not
 * count. Letters include accented and combining characters, so Vietnamese and
 * Spanish words count like English ones.
 */
final class TextAmount
{
    public static function words(string $text): int
    {
        return (int) preg_match_all('/(?:\p{L}\p{M}*){2,}/u', $text);
    }

    public static function isEnough(string $text, int $minimumWords): bool
    {
        return self::words($text) >= $minimumWords;
    }
}
