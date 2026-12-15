<?php

declare(strict_types=1);

namespace App\Uploads;

use RuntimeException;

final class DuplicateDocument extends RuntimeException
{
    public static function inHousehold(): self
    {
        return new self('This exact file has already been uploaded to your household.');
    }
}
