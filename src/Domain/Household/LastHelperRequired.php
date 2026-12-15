<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Household;

use Letterbridge\Domain\LetterbridgeException;

final class LastHelperRequired extends LetterbridgeException
{
    public static function forRemoval(): self
    {
        return new self('A household must keep at least one Helper, so its last Helper cannot be removed.');
    }

    public static function forDemotion(): self
    {
        return new self('A household must keep at least one Helper, so its last Helper cannot become a Member.');
    }
}
