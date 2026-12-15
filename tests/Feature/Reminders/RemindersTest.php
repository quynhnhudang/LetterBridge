<?php

declare(strict_types=1);

use App\Jobs\SendReminder;
use App\Mail\DeadlineReminderMail;
use App\Models\Counterparty;
use App\Models\HouseholdMember;
use App\Models\Obligation;
use App\Models\ReminderDelivery;
use App\Models\User;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;
use Letterbridge\Domain\Obligation\ObligationStatus;
use Letterbridge\Domain\Reminder\ReminderKind;

/*
 * Reminders 7 days and 1 day before the due day, at 08:00 in each member's
 * own time zone (D15), to every member with reminders on (D16), with only
 * the kind of letter, the due date and a link (D17), and never more than a
 * day late (D18).
 */

beforeEach(function (): void {
    Mail::fake();

    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->household->memberFor($this->helper)?->update(['timezone' => 'America/Los_Angeles', 'language' => Language::English]);

    $this->parent = addToHousehold($this->household, HouseholdRole::Member);
    $this->household->memberFor($this->parent)?->update(['timezone' => 'America/Los_Angeles', 'language' => Language::Vietnamese]);

    // Due January 15, 2027 in Los Angeles: the end of that day is 07:59:59 UTC on the 16th.
    $this->obligation = Obligation::factory()->for($this->household)->create([
        'due_at' => '2027-01-16 07:59:59',
        'amount_cents' => 8712,
        'account_last4' => '0093',
        'counterparty_id' => Counterparty::query()->create(['household_id' => $this->household->id, 'name' => 'Sample Power Co.'])->id,
    ]);
});

function sendRemindersAt(string $utc): void
{
    test()->travelTo(new DateTimeImmutable($utc, new DateTimeZone('UTC')));
    test()->artisan('reminders:send')->assertSuccessful();
}

function remindersTo(User $user): int
{
    return Mail::sent(DeadlineReminderMail::class, fn (DeadlineReminderMail $mail): bool => $mail->hasTo($user->email))->count();
}

it('reminds every member a week before, at 08:00 their time, in their language', function (): void {
    sendRemindersAt('2027-01-08 16:00:00');

    Mail::assertSent(DeadlineReminderMail::class, fn (DeadlineReminderMail $mail): bool => $mail->hasTo($this->helper->email) && $mail->locale === 'en' && $mail->kind === ReminderKind::SevenDaysBefore);
    Mail::assertSent(DeadlineReminderMail::class, fn (DeadlineReminderMail $mail): bool => $mail->hasTo($this->parent->email) && $mail->locale === 'vi');

    expect(ReminderDelivery::query()->whereNotNull('sent_at')->count())->toBe(2);
});

it('reminds again the day before', function (): void {
    sendRemindersAt('2027-01-14 16:05:00');

    Mail::assertSent(DeadlineReminderMail::class, fn (DeadlineReminderMail $mail): bool => $mail->hasTo($this->helper->email) && $mail->kind === ReminderKind::OneDayBefore);
});

it('sends nothing before 08:00 local, and each reminder only once', function (): void {
    sendRemindersAt('2027-01-08 15:59:00');
    expect(Mail::sent(DeadlineReminderMail::class))->toHaveCount(0);

    sendRemindersAt('2027-01-08 16:00:00');
    sendRemindersAt('2027-01-08 16:15:00');
    sendRemindersAt('2027-01-09 09:00:00');

    expect(remindersTo($this->helper))->toBe(1)
        ->and(remindersTo($this->parent))->toBe(1);
});

it('uses each member\'s own time zone', function (): void {
    $this->household->memberFor($this->parent)?->update(['timezone' => 'Asia/Ho_Chi_Minh']);

    // 08:00 on January 8 in Ho Chi Minh City is 01:00 UTC, when it is still the evening before in Los Angeles.
    sendRemindersAt('2027-01-08 01:00:00');

    expect(remindersTo($this->parent))->toBe(1)
        ->and(remindersTo($this->helper))->toBe(0);
});

it('skips a reminder more than a day late', function (): void {
    sendRemindersAt('2027-01-09 16:00:00');

    expect(Mail::sent(DeadlineReminderMail::class))->toHaveCount(0)
        ->and(ReminderDelivery::count())->toBe(0);
});

it('does not remind about deadlines that are done, dismissed or have no due date', function (array $attributes): void {
    $this->obligation->update($attributes);

    sendRemindersAt('2027-01-08 16:00:00');

    expect(Mail::sent(DeadlineReminderMail::class))->toHaveCount(0);
})->with([
    'done' => [['status' => ObligationStatus::Done]],
    'dismissed' => [['status' => ObligationStatus::Dismissed]],
    'no due date' => [['due_at' => null]],
]);

it('does not remind a member whose reminders a Helper turned off', function (): void {
    $member = $this->household->memberFor($this->parent);
    assert($member instanceof HouseholdMember);

    $this->actingAs($this->helper)
        ->patch(route('households.members.update', [$this->household, $member]), [
            'role' => 'member', 'language' => 'vi', 'timezone' => 'America/Los_Angeles', 'reminders_enabled' => '0',
        ])->assertRedirect();

    sendRemindersAt('2027-01-08 16:00:00');

    expect($member->refresh()->reminders_enabled)->toBeFalse()
        ->and(remindersTo($this->parent))->toBe(0)
        ->and(remindersTo($this->helper))->toBe(1);
    $this->get(route('households.show', $this->household))->assertSee('Reminders off');
});

it('checks again when sending, so a deadline closed in the meantime is not reminded', function (): void {
    $delivery = ReminderDelivery::query()->create([
        'obligation_id' => $this->obligation->id,
        'household_member_id' => $this->household->memberFor($this->helper)?->id,
        'kind' => ReminderKind::SevenDaysBefore,
        'scheduled_for' => '2027-01-08 16:00:00',
    ]);
    $this->obligation->update(['status' => ObligationStatus::Done]);
    $this->travelTo(new DateTimeImmutable('2027-01-08 16:01:00', new DateTimeZone('UTC')));

    SendReminder::dispatch($delivery);

    expect(Mail::sent(DeadlineReminderMail::class))->toHaveCount(0)
        ->and($delivery->refresh()->sent_at)->toBeNull();
});

it('reminds only the deadline\'s own household', function (): void {
    [$other, $outsider] = householdWith(HouseholdRole::Helper);
    $other->update(['timezone' => 'America/Los_Angeles']);
    $other->memberFor($outsider)?->update(['timezone' => 'America/Los_Angeles']);

    sendRemindersAt('2027-01-08 16:00:00');

    expect(remindersTo($outsider))->toBe(0)
        ->and(Mail::sent(DeadlineReminderMail::class))->toHaveCount(2);
});

it('says only the kind of letter, the due date and where to look: never the sender, amount or account', function (): void {
    $html = (new DeadlineReminderMail($this->obligation, ReminderKind::SevenDaysBefore))->locale('en')->render();
    $mail = (new DeadlineReminderMail($this->obligation, ReminderKind::OneDayBefore))->locale('en');

    expect($html)->toContain('A deadline is in 7 days')
        ->toContain('January 15, 2027')
        ->toContain('Kind of letter: Bill')
        ->toContain(e(route('households.obligations.index', $this->household)))
        ->not->toContain('Sample Power Co.')
        ->not->toContain('87.12')
        ->not->toContain('0093');
    $mail->assertHasSubject('Reminder: a deadline on January 15, 2027');
});

it('is written in the member\'s language', function (): void {
    $html = (new DeadlineReminderMail($this->obligation, ReminderKind::OneDayBefore))->locale('vi')->render();

    expect($html)->toContain('lang="vi"')
        ->toContain('15 tháng 1 năm 2027')
        ->toContain(__('Kind of letter: :type', ['type' => __('Bill', [], 'vi')], 'vi'));
});

it('logs only the delivery when sending fails for good, never the address', function (): void {
    $delivery = ReminderDelivery::query()->create([
        'obligation_id' => $this->obligation->id,
        'household_member_id' => $this->household->memberFor($this->parent)?->id,
        'kind' => ReminderKind::OneDayBefore,
        'scheduled_for' => '2027-01-14 16:00:00',
    ]);
    $logged = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
        $logged[] = $event->message.' '.json_encode($event->context);
    });

    (new SendReminder($delivery))->failed(new RuntimeException('Mailbox '.$this->parent->email.' is full'));

    expect($logged)->toHaveCount(1)
        ->and($logged[0])->toContain('Sending a reminder failed.')
        ->and($logged[0])->not->toContain($this->parent->email);
});

it('runs every 15 minutes from the scheduler', function (): void {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'reminders:send'));

    expect($event?->expression)->toBe('*/15 * * * *');
});
