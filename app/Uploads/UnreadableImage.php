<?php

declare(strict_types=1);

namespace App\Uploads;

use RuntimeException;

final class UnreadableImage extends RuntimeException
{
    public static function corrupt(): self
    {
        return new self('The image could not be read. Try taking the photo again.');
    }

    public static function tooLarge(): self
    {
        return new self('The image has too many pixels. Try a lower camera resolution.');
    }
}
