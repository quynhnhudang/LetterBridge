<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

use Letterbridge\Domain\LetterbridgeException;

/**
 * A value that does not make sense as an amount, a date or a position in a
 * letter. Messages are fixed strings, never the rejected input.
 */
final class InvalidValue extends LetterbridgeException
{
    public static function amount(): self
    {
        return new self('Enter an amount like 1,234.56, with no minus sign.');
    }

    public static function date(): self
    {
        return new self('Enter a real date.');
    }

    public static function timezone(): self
    {
        return new self('The time zone is not a known time zone.');
    }

    public static function span(): self
    {
        return new self('A source span needs a page from 1 and an end after its start.');
    }

    public static function page(): self
    {
        return new self('Letter pages are numbered from 1, in order.');
    }

    public static function duplicateField(): self
    {
        return new self('Each field can be proposed only once.');
    }
}
