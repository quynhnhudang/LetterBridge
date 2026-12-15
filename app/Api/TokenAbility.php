<?php

declare(strict_types=1);

namespace App\Api;

/**
 * What an API token may do (D24). A token gets one or both.
 */
enum TokenAbility: string
{
    case ReadObligations = 'obligations:read';
    case WriteObligations = 'obligations:write';

    public function label(): string
    {
        return match ($this) {
            self::ReadObligations => __('See deadlines and letter statuses'),
            self::WriteObligations => __('Mark deadlines done (and dismiss them, for Helpers)'),
        };
    }
}
