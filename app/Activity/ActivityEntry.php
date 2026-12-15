<?php

declare(strict_types=1);

namespace App\Activity;

use Illuminate\Support\Carbon;

/**
 * One line of the activity page: when, what happened, and where to look.
 */
final readonly class ActivityEntry
{
    public function __construct(
        public Carbon $at,
        public string $sentence,
        public ?string $url = null,
        public ?string $linkText = null,
        public bool $viaApi = false,
    ) {}
}
