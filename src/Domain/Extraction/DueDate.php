<?php

declare(strict_types=1);

namespace Letterbridge\Domain\Extraction;

use DateTimeImmutable;
use DateTimeZone;
use Exception;

/**
 * The day something is due, in the household's time zone. "Due December 22"
 * means until the end of that day where the family lives, so the deadline
 * is 23:59:59 local time, stored in UTC.
 */
final readonly class DueDate
{
    private function __construct(
        public string $date,
        public string $timezone,
    ) {}

    /**
     * @param  string  $date  "2026-12-22"
     *
     * @throws InvalidValue
     */
    public static function fromString(string $date, string $timezone): self
    {
        $zone = self::zone($timezone);
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $zone);

        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw InvalidValue::date();
        }

        return new self($date, $timezone);
    }

    /**
     * For a date written without a year ("Due December 30"): the first such
     * day on or after the reference day, usually the day the letter arrived.
     * February 29 moves to the next leap year.
     *
     * @param  string  $onOrAfter  "2026-12-01"
     *
     * @throws InvalidValue
     */
    public static function nextOccurrence(int $month, int $day, string $onOrAfter, string $timezone): self
    {
        $reference = self::fromString($onOrAfter, $timezone);
        $year = (int) substr($reference->date, 0, 4);

        for ($candidateYear = $year; $candidateYear <= $year + 8; $candidateYear++) {
            if (! checkdate($month, $day, $candidateYear)) {
                continue;
            }

            $candidate = sprintf('%04d-%02d-%02d', $candidateYear, $month, $day);

            if ($candidate >= $reference->date) {
                return new self($candidate, $timezone);
            }
        }

        throw InvalidValue::date();
    }

    /** The last second of the due day in the household's time zone, as a UTC time. */
    public function deadlineUtc(): DateTimeImmutable
    {
        return (new DateTimeImmutable($this->date.' 23:59:59', self::zone($this->timezone)))
            ->setTimezone(new DateTimeZone('UTC'));
    }

    private static function zone(string $timezone): DateTimeZone
    {
        try {
            return new DateTimeZone($timezone);
        } catch (Exception) {
            throw InvalidValue::timezone();
        }
    }
}
