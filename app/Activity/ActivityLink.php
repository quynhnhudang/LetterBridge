<?php

declare(strict_types=1);

namespace App\Activity;

/**
 * Where an activity entry points, and the words for that link.
 */
final readonly class ActivityLink
{
    public function __construct(
        public string $url,
        public string $text,
    ) {}
}
