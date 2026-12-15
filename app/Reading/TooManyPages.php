<?php

declare(strict_types=1);

namespace App\Reading;

use RuntimeException;

final class TooManyPages extends RuntimeException
{
    public static function limit(int $maximum): self
    {
        return new self("The document has more than {$maximum} pages.");
    }
}
