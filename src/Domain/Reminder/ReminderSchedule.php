<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Reminder;

use DateTimeImmutable;
use DateTimeZone;
use Letterbridge\Domain\Extraction\InvalidValue;

/**
 * When reminders go out (decisions D15 and D18): a set number of days before
 * the due day, at 08:00 in the member's own time zone, and only within a day
 * of that moment, so a reminder missed while the scheduler was down is sent
 * late or not at all, never days later.
 */
final readonly class ReminderSchedule
{
    public const int SEND_HOUR = 8;

    public const int LATEST_DELAY_SECONDS = 24 * 60 * 60;

    /**
     * The moment, in UTC, to send $kind for a deadline due on $dueDay
     * (Y-m-d, the calendar day in the household's time zone).
     */
    public function sendAt(string $dueDay, ReminderKind $kind, string $memberTimezone): DateTimeImmutable
    {
        try {
            $zone = new DateTimeZone($memberTimezone);
        } catch (\Exception) {
            throw InvalidValue::timezone();
        }

        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $dueDay, $zone);

        if ($day === false || $day->format('Y-m-d') !== $dueDay) {
            throw InvalidValue::date();
        }

        return $day
            ->modify(sprintf('-%d days', $kind->daysBefore()))
            ->setTime(self::SEND_HOUR, 0)
            ->setTimezone(new DateTimeZone('UTC'));
    }

    /** Whether a reminder meant for $sendAt should go out at $now. */
    public function isDue(DateTimeImmutable $sendAt, DateTimeImmutable $now): bool
    {
        $late = $now->getTimestamp() - $sendAt->getTimestamp();

        return $late >= 0 && $late < self::LATEST_DELAY_SECONDS;
    }
}
