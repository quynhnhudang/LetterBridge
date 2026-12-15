<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\DueDate;
use Letterbridge\Domain\Extraction\InvalidValue;

it('makes the deadline the end of the due day where the family lives, in UTC', function (string $date, string $zone, string $utc): void {
    expect(DueDate::fromString($date, $zone)->deadlineUtc()->format('Y-m-d H:i:s e'))->toBe($utc);
})->with([
    'Los Angeles in winter (UTC-8)' => ['2026-12-22', 'America/Los_Angeles', '2026-12-23 07:59:59 UTC'],
    'Los Angeles in summer (UTC-7)' => ['2027-07-01', 'America/Los_Angeles', '2027-07-02 06:59:59 UTC'],
    'New York, the day clocks go forward' => ['2027-03-14', 'America/New_York', '2027-03-15 03:59:59 UTC'],
    'New York, the day clocks go back' => ['2026-11-01', 'America/New_York', '2026-11-02 04:59:59 UTC'],
    'Ho Chi Minh City (UTC+7, no daylight saving)' => ['2027-01-20', 'Asia/Ho_Chi_Minh', '2027-01-20 16:59:59 UTC'],
    'UTC' => ['2027-01-20', 'UTC', '2027-01-20 23:59:59 UTC'],
]);

it('rejects dates that do not exist and unknown time zones', function (string $date, string $zone): void {
    DueDate::fromString($date, $zone);
})->with([
    'February 30' => ['2027-02-30', 'UTC'],
    'not a date' => ['next week', 'UTC'],
    'wrong format' => ['12/22/2026', 'UTC'],
    'unknown zone' => ['2027-01-20', 'Mars/Olympus_Mons'],
])->throws(InvalidValue::class);

it('places a date written without a year on or after the reference day', function (int $month, int $day, string $reference, string $expected): void {
    expect(DueDate::nextOccurrence($month, $day, $reference, 'UTC')->date)->toBe($expected);
})->with([
    'later this year' => [12, 30, '2026-12-01', '2026-12-30'],
    'the same day' => [12, 1, '2026-12-01', '2026-12-01'],
    'already passed, so next year' => [1, 15, '2026-12-01', '2027-01-15'],
    'February 29 waits for a leap year' => [2, 29, '2026-12-01', '2028-02-29'],
]);
