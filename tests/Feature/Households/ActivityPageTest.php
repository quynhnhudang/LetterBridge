<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Household;
use App\Models\Obligation;
use App\Models\User;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/*
 * The activity page: what happened in a household, newest first, for
 * Helpers only (D25). It shows who did what, never IP addresses or values.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->helper->update(['name' => 'Linh Helper']);
});

/**
 * @param  array<string, scalar|null>  $metadata
 */
function logged(Household $household, ActivityAction $action, string $subjectType, string $subjectId, ?User $actor, array $metadata = [], string $at = '2027-01-15 16:30:00'): void
{
    (new ActivityLog)->forceFill([
        'household_id' => $household->id,
        'actor_id' => $actor?->id,
        'action' => $action,
        'subject_type' => $subjectType,
        'subject_id' => $subjectId,
        'metadata' => $metadata === [] ? null : $metadata,
        'ip' => '203.0.113.9',
        'created_at' => $at,
    ])->save();
}

function activityPage(?int $page = null): string
{
    $household = test()->household;

    return (string) test()->actingAs(test()->helper)
        ->get(route('households.activity.index', $page === null ? $household : [$household, 'page' => $page]))
        ->assertOk()
        ->getContent();
}

it('lets Helpers see the activity, linked from the household page', function (): void {
    $this->actingAs($this->helper)
        ->get(route('households.show', $this->household))
        ->assertSee(route('households.activity.index', $this->household));
});

it('refuses Members, and does not link to it for them', function (): void {
    $member = addToHousehold($this->household);

    $this->actingAs($member)->get(route('households.activity.index', $this->household))->assertForbidden();
    $this->actingAs($member)
        ->get(route('households.show', $this->household))
        ->assertDontSee(route('households.activity.index', $this->household));
});

it('describes what happened, newest first, in the household\'s time zone', function (): void {
    $document = Document::factory()->for($this->household)->create();
    logged($this->household, ActivityAction::DocumentUploaded, 'Document', $document->id, $this->helper, at: '2027-01-15 16:30:00');
    logged($this->household, ActivityAction::DocumentRead, 'Document', $document->id, null, at: '2027-01-15 16:31:00');

    $page = activityPage();

    // 16:31 UTC is 8:31 AM in Los Angeles.
    expect($page)->toContain('January 15, 2027 8:31 AM')
        ->and(strpos($page, 'Letterbridge read a letter.'))->toBeLessThan(strpos($page, 'Linh Helper uploaded a letter.'));
});

it('has a sentence for every action', function (ActivityAction $action, string $expected): void {
    logged($this->household, $action, 'Document', 'gone', $this->helper, ['role' => 'member']);

    expect(activityPage())->toContain($expected);
})->with([
    [ActivityAction::HouseholdCreated, 'Linh Helper created the household.'],
    [ActivityAction::MemberInvited, 'Linh Helper invited someone to join as a Member.'],
    [ActivityAction::MemberJoined, 'Linh Helper joined the household as a Member.'],
    [ActivityAction::MemberUpdated, 'Linh Helper changed the settings of someone who has left.'],
    [ActivityAction::MemberRemoved, 'Linh Helper removed someone from the household.'],
    [ActivityAction::DocumentUploaded, 'Linh Helper uploaded a letter.'],
    [ActivityAction::DocumentDownloaded, 'Linh Helper downloaded a letter.'],
    [ActivityAction::DocumentRead, 'Linh Helper read a letter.'],
    [ActivityAction::DocumentReadFailed, 'Linh Helper could not read a letter.'],
    [ActivityAction::DocumentReadRetried, 'Linh Helper asked for a letter to be read again.'],
    [ActivityAction::DocumentExtracted, 'Linh Helper looked for dates and amounts in a letter.'],
    [ActivityAction::DocumentConfirmed, 'Linh Helper checked and confirmed a letter.'],
    [ActivityAction::DocumentReopened, 'Linh Helper reopened a letter for review.'],
    [ActivityAction::ObligationDone, 'Linh Helper marked a deadline done.'],
    [ActivityAction::ObligationDismissed, 'Linh Helper dismissed a deadline.'],
    [ActivityAction::TokenCreated, 'Linh Helper created an API token.'],
    [ActivityAction::TokenRevoked, 'Linh Helper revoked an API token.'],
]);

it('links to letters, deadlines and people that still exist', function (): void {
    $document = Document::factory()->for($this->household)->create();
    $obligation = Obligation::factory()->for($this->household)->create();
    $member = $this->household->memberFor($this->helper);

    logged($this->household, ActivityAction::DocumentUploaded, 'Document', $document->id, $this->helper);
    logged($this->household, ActivityAction::ObligationDone, 'Obligation', $obligation->id, $this->helper);
    logged($this->household, ActivityAction::MemberUpdated, 'HouseholdMember', (string) $member?->id, $this->helper);

    expect(activityPage())
        ->toContain(route('households.documents.show', [$this->household, $document]))
        ->toContain(route('households.documents.show', [$this->household, $obligation->document_id]))
        ->toContain(route('households.members.edit', [$this->household, $member]))
        ->toContain('Linh Helper changed the settings of Linh Helper.');
});

it('names people who have left only as "someone who has left", without links', function (): void {
    $leaver = addToHousehold($this->household);
    $leaver->update(['name' => 'Former Person']);
    $membership = $this->household->memberFor($leaver);
    logged($this->household, ActivityAction::DocumentDownloaded, 'Document', 'some-id', $leaver);
    logged($this->household, ActivityAction::MemberUpdated, 'HouseholdMember', (string) $membership?->id, $this->helper);

    $this->actingAs($this->helper)->delete(route('households.members.destroy', [$this->household, $membership]));
    $this->flushSession(); // The flash message after removing names them once; the activity list must not.

    expect(activityPage())
        ->toContain('Someone who has left downloaded a letter.')
        ->toContain('Linh Helper changed the settings of someone who has left.')
        ->not->toContain('Former Person')
        ->not->toContain(route('households.members.edit', [$this->household, (string) $membership?->id]));
});

it('says which actions came through the API', function (): void {
    logged($this->household, ActivityAction::ObligationDone, 'Obligation', 'by-script', $this->helper, ['via' => 'api'], '2027-01-15 16:31:00');
    logged($this->household, ActivityAction::ObligationDismissed, 'Obligation', 'by-hand', $this->helper, at: '2027-01-15 16:30:00');

    $page = (string) preg_replace('/\s+/', ' ', activityPage());

    expect($page)->toContain('Linh Helper marked a deadline done. <span class="muted">(through the API)</span>')
        ->and(substr_count($page, 'through the API'))->toBe(1);
});

it('never shows IP addresses or recorded values', function (): void {
    $document = Document::factory()->for($this->household)->create();
    logged($this->household, ActivityAction::DocumentUploaded, 'Document', $document->id, $this->helper, ['mime' => 'application/pdf', 'size_bytes' => 4_812_345]);
    logged($this->household, ActivityAction::DocumentRead, 'Document', $document->id, null, ['pages' => 3, 'ocr_pages' => 1, 'words' => 98_765]);

    expect(activityPage())
        ->not->toContain('203.0.113.9')
        ->not->toContain('4812345')
        ->not->toContain('98765')
        ->not->toContain('application/pdf')
        ->not->toContain((string) $document->original_name);
});

it('shows 50 entries a page, with a link to older ones', function (): void {
    foreach (range(1, 51) as $minute) {
        logged($this->household, ActivityAction::DocumentDownloaded, 'Document', "doc-{$minute}", $this->helper, at: sprintf('2027-01-15 16:%02d:00', $minute));
    }

    $first = activityPage();
    $second = activityPage(2);

    expect(substr_count($first, 'downloaded a letter.'))->toBe(50)
        ->and($first)->toContain('Older')->not->toContain('Newer')
        ->and(substr_count($second, 'downloaded a letter.'))->toBe(1)
        ->and($second)->toContain('Newer')->toContain('January 15, 2027 8:01 AM');
});

it('is written in the Helper\'s interface language', function (): void {
    $this->helper->update(['locale' => Language::Vietnamese]);
    logged($this->household, ActivityAction::ObligationDone, 'Obligation', 'gone', $this->helper);

    expect(activityPage())
        ->toContain(__(':actor marked a deadline done.', ['actor' => 'Linh Helper'], 'vi'))
        ->toContain('15 tháng 1 năm 2027');
});

it('escapes names, which people choose themselves', function (): void {
    $this->helper->update(['name' => '<b>Bold</b>']);
    logged($this->household, ActivityAction::DocumentUploaded, 'Document', 'gone', $this->helper);

    expect(activityPage())->toContain('&lt;b&gt;Bold&lt;/b&gt; uploaded a letter.')->not->toContain('<b>Bold</b>');
});
