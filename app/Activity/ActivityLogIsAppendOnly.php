<?php

declare(strict_types=1);

namespace App\Activity;

use LogicException;

final class ActivityLogIsAppendOnly extends LogicException
{
    public static function forOperation(string $operation): self
    {
        return new self("The activity log is append-only: {$operation} is not allowed.");
    }
}
