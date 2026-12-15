<?php

declare(strict_types=1);

use App\Models\Counterparty;
use App\Models\Document;
use App\Models\HouseholdMember;
use App\Models\Obligation;
use App\Translation\LetterSummary;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\DocumentType;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * The plain-language summary on a confirmed letter's page (D27): built only
 * from confirmed values and fixed sentences, in the reader's own language.
 */

beforeEach(function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-02 12:00:00', new DateTimeZone('UTC')));

    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->parent = addToHousehold($this->household, HouseholdRole::Member);
    $this->sender = Counterparty::query()->create(['household_id' => $this->household->id, 'name' => 'Sample Power Co.']);

    // Due January 15, 2027 in Los Angeles: the end of that day is 07:59:59 UTC on the 16th.
    $this->obligation = Obligation::factory()->for($this->household)->create([
        'due_at' => '2027-01-16 07:59:59',
        'amount_cents' => 8712,
        'counterparty_id' => $this->sender->id,
    ]);
});

function readerOf(Obligation $obligation, Language $language = Language::English, bool $reminders = true): HouseholdMember
{
    $member = $obligation->household->members()->where('role', HouseholdRole::Member)->firstOrFail();
    $member->update(['language' => $language, 'reminders_enabled' => $reminders]);

    return $member;
}

/**
 * @param  array<string, mixed>  $changes
 */
function summaryOf(Obligation $obligation, array $changes = [], ?HouseholdMember $reader = null): string
{
    $obligation->update($changes);

    return implode(' ', LetterSummary::for($obligation->refresh(), $reader ?? readerOf($obligation))->sentences);
}

it('shows a Member a summary of a confirmed bill', function (): void {
    readerOf($this->obligation);

    $this->actingAs($this->parent)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk()
        ->assertSee('In short')
        ->assertSee('Sample Power Co. sent a bill. Pay $87.12 by January 15, 2027. It is still to do. Email reminders are on for you.');
});

it('writes the summary in the reader\'s own language, marked as a machine translation', function (): void {
    readerOf($this->obligation, Language::Vietnamese);

    $page = $this->actingAs($this->parent)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk();

    // The page itself is in the person's interface language (English here);
    // the summary is in their household language, and says it is a machine translation.
    $page->assertSee('<html lang="en">', false)
        ->assertSee('lang="vi"', false)
        ->assertSee(__('In short', [], 'vi'))
        ->assertSee(__('Machine translation, not yet reviewed.', [], 'vi'))
        ->assertSee('15 tháng 1 năm 2027')
        ->assertSee(__('Pay :amount by :date.', ['amount' => '$87.12', 'date' => '15 tháng 1 năm 2027'], 'vi'));

    expect(__('Pay :amount by :date.', [], 'vi'))->not->toBe('Pay :amount by :date.');
});

it('does not repeat the machine translation note when the page is already in that language', function (): void {
    readerOf($this->obligation, Language::Vietnamese);
    $this->parent->update(['locale' => Language::Vietnamese]);

    $html = $this->actingAs($this->parent)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk()
        ->getContent();

    expect(substr_count((string) $html, __('Machine translation, not yet reviewed.', [], 'vi')))->toBe(1);
});

it('also shows the summary to Helpers, in their own language', function (): void {
    $this->household->memberFor($this->helper)?->update(['language' => Language::Spanish]);

    $this->actingAs($this->helper)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk()
        ->assertSee('lang="es"', false)
        ->assertSee('15 de enero de 2027');
});

it('shows no summary until a letter is confirmed', function (DocumentStatus $status): void {
    Document::query()->whereKey($this->obligation->document_id)->update(['status' => $status]);

    $this->actingAs($this->parent)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk()
        ->assertDontSee('In short');
})->with([DocumentStatus::NeedsReview, DocumentStatus::Reading]);

it('names the kind of letter, with or without a sender', function (DocumentType $type, bool $withSender, string $expected): void {
    $summary = summaryOf($this->obligation, [
        'document_type' => $type,
        'counterparty_id' => $withSender ? $this->sender->id : null,
        'amount_cents' => null,
        'due_at' => null,
    ]);

    expect($summary)->toBe($expected);
})->with([
    [DocumentType::Bill, true, 'Sample Power Co. sent a bill. It is still to do.'],
    [DocumentType::Insurance, true, 'Sample Power Co. sent a letter about insurance. It is still to do.'],
    [DocumentType::School, true, 'Sample Power Co. sent a letter from school. It is still to do.'],
    [DocumentType::Appointment, true, 'Sample Power Co. sent a letter about an appointment. It is still to do.'],
    [DocumentType::Government, true, 'Sample Power Co. sent a letter from a government office. It is still to do.'],
    [DocumentType::Other, true, 'Sample Power Co. sent a letter. It is still to do.'],
    [DocumentType::Bill, false, 'This letter is a bill. It is still to do.'],
    [DocumentType::Insurance, false, 'This letter is about insurance. It is still to do.'],
    [DocumentType::School, false, 'This letter is from a school. It is still to do.'],
    [DocumentType::Appointment, false, 'This letter is about an appointment. It is still to do.'],
    [DocumentType::Government, false, 'This letter is from a government office. It is still to do.'],
    [DocumentType::Other, false, 'It is still to do.'],
]);

it('says what to pay or when, from whichever values were confirmed', function (DocumentType $type, ?int $cents, bool $withDate, string $expected): void {
    $summary = summaryOf($this->obligation, [
        'document_type' => $type,
        'counterparty_id' => null,
        'amount_cents' => $cents,
        'due_at' => $withDate ? '2027-01-16 07:59:59' : null,
        'status' => ObligationStatus::Done,
    ]);

    expect($summary)->toBe($expected);
})->with([
    [DocumentType::Bill, 8712, true, 'This letter is a bill. Pay $87.12 by January 15, 2027. Someone in your household marked it done.'],
    [DocumentType::Bill, 8712, false, 'This letter is a bill. Pay $87.12. Someone in your household marked it done.'],
    [DocumentType::Bill, null, true, 'This letter is a bill. Pay by January 15, 2027. Someone in your household marked it done.'],
    [DocumentType::Insurance, 123456, true, 'This letter is about insurance. The amount is $1,234.56, due by January 15, 2027. Someone in your household marked it done.'],
    [DocumentType::School, 2500, false, 'This letter is from a school. The amount is $25.00. Someone in your household marked it done.'],
    [DocumentType::Government, null, true, 'This letter is from a government office. It is due by January 15, 2027. Someone in your household marked it done.'],
    [DocumentType::Appointment, 3000, true, 'This letter is about an appointment. The appointment is on January 15, 2027. The amount is $30.00. Someone in your household marked it done.'],
]);

it('says when a deadline was dismissed', function (): void {
    expect(summaryOf($this->obligation, ['status' => ObligationStatus::Dismissed]))
        ->toBe('Sample Power Co. sent a bill. Pay $87.12 by January 15, 2027. A Helper dismissed it, so no one gets reminders about it.');
});

it('mentions reminders only when the reader gets them and the due day is still ahead', function (): void {
    expect(summaryOf($this->obligation, [], readerOf($this->obligation, reminders: false)))
        ->toEndWith('It is still to do.');

    $this->travelTo(new DateTimeImmutable('2027-01-20 12:00:00', new DateTimeZone('UTC')));

    expect(summaryOf($this->obligation))->toEndWith('It is still to do.');
});

it('uses the due day in the household\'s time zone', function (): void {
    // 07:59:59 UTC on the 16th is still the 15th in Los Angeles.
    expect(summaryOf($this->obligation))->toContain('January 15, 2027')->not->toContain('January 16');
});

it('escapes a sender\'s name taken from the letter', function (): void {
    $this->sender->update(['name' => '<b>Bold</b> Co.']);

    $this->actingAs($this->parent)
        ->get(route('households.documents.show', [$this->household, $this->obligation->document_id]))
        ->assertOk()
        ->assertSee('&lt;b&gt;Bold&lt;/b&gt; Co. sent a bill.', false)
        ->assertDontSee('<b>Bold</b>', false);
});
