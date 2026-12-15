<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Reminder;

/**
 * The reminders sent for each open deadline (decision D15).
 */
enum ReminderKind: string
{
    case SevenDaysBefore = 'days_before_7';
    case OneDayBefore = 'days_before_1';

    public function daysBefore(): int
    {
        return match ($this) {
            self::SevenDaysBefore => 7,
            self::OneDayBefore => 1,
        };
    }
}
