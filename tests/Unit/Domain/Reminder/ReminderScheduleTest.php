<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\InvalidValue;
use Letterbridge\Domain\Reminder\ReminderKind;
use Letterbridge\Domain\Reminder\ReminderSchedule;

function utc(string $time): DateTimeImmutable
{
    return new DateTimeImmutable($time, new DateTimeZone('UTC'));
}

it('sends at 08:00 in the member\'s time zone, 7 days and 1 day before the due day', function (ReminderKind $kind, string $timezone, string $expected): void {
    expect((new ReminderSchedule)->sendAt('2027-01-15', $kind, $timezone)->format('Y-m-d H:i:s e'))->toBe($expected);
})->with([
    'a week before, Los Angeles' => [ReminderKind::SevenDaysBefore, 'America/Los_Angeles', '2027-01-08 16:00:00 UTC'],
    'the day before, Los Angeles' => [ReminderKind::OneDayBefore, 'America/Los_Angeles', '2027-01-14 16:00:00 UTC'],
    'the day before, Ho Chi Minh City' => [ReminderKind::OneDayBefore, 'Asia/Ho_Chi_Minh', '2027-01-14 01:00:00 UTC'],
]);

it('keeps 08:00 local across daylight-saving changes', function (): void {
    $schedule = new ReminderSchedule;

    // New York moves to summer time on 2027-03-14: a week before is still winter time.
    expect($schedule->sendAt('2027-03-15', ReminderKind::OneDayBefore, 'America/New_York')->format('Y-m-d H:i'))->toBe('2027-03-14 12:00')
        ->and($schedule->sendAt('2027-03-15', ReminderKind::SevenDaysBefore, 'America/New_York')->format('Y-m-d H:i'))->toBe('2027-03-08 13:00');
});

it('counts days across month and year ends', function (): void {
    expect((new ReminderSchedule)->sendAt('2027-01-03', ReminderKind::SevenDaysBefore, 'UTC')->format('Y-m-d H:i'))->toBe('2026-12-27 08:00');
});

it('is due from its moment until a day later, and not before or after', function (string $now, bool $due): void {
    expect((new ReminderSchedule)->isDue(utc('2027-01-08 16:00:00'), utc($now)))->toBe($due);
})->with([
    'a second early' => ['2027-01-08 15:59:59', false],
    'on time' => ['2027-01-08 16:00:00', true],
    'nearly a day late' => ['2027-01-09 15:59:59', true],
    'a day late' => ['2027-01-09 16:00:00', false],
]);

it('refuses an impossible due day or an unknown time zone', function (string $day, string $timezone): void {
    (new ReminderSchedule)->sendAt($day, ReminderKind::OneDayBefore, $timezone);
})->throws(InvalidValue::class)->with([
    'impossible day' => ['2027-02-30', 'UTC'],
    'unknown time zone' => ['2027-01-15', 'Mars/Olympus_Mons'],
]);
