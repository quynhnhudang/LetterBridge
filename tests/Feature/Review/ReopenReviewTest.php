<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\FieldReview;
use App\Models\Obligation;
use App\Models\Review;
use App\Vault\DocumentVault;
use Illuminate\Testing\TestResponse;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * A Helper who confirmed something wrong can send the letter back to review
 * (decision D12). The open deadline is dismissed, a done one stays done, and
 * every earlier round stays in the history.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->document = documentAwaitingReview($this->household);
    $this->actingAs($this->helper);

    // First round: the Helper confirms a wrong due date.
    $this->post(route('households.documents.confirm', [$this->household, $this->document]), bill(['due_date' => '2027-01-05']));
});

/**
 * @param  array<string, string>  $changes
 * @return array<string, string>
 */
function bill(array $changes = []): array
{
    return [
        'document_type' => 'bill',
        'counterparty' => 'Sample Power Co.',
        'amount' => '87.12',
        'due_date' => '2027-01-15',
        'account_reference' => 'SPC-4821-0093',
        'action_required' => 'Please pay by the due date.',
        ...$changes,
    ];
}

function reopen(Document $document): TestResponse
{
    return test()->post(route('households.documents.reopen.store', [$document->household_id, $document]));
}

it('explains what will happen before reopening', function (): void {
    $this->get(route('households.documents.reopen', [$this->household, $this->document]))->assertOk()
        ->assertSee('Its current deadline will be dismissed')
        ->assertSee('What was confirmed before stays in the letter&#039;s history.', false);

    expect($this->document->refresh()->status)->toBe(DocumentStatus::Confirmed);
});

it('dismisses the open deadline, sends the letter back to review, and logs both', function (): void {
    $first = Obligation::query()->sole();

    reopen($this->document)
        ->assertRedirect(route('households.documents.review', [$this->household, $this->document]))
        ->assertSessionHas('status', 'Reopened. Check the details again, then confirm.');

    $review = Review::query()->sole();

    expect($this->document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
        ->and($first->refresh()->status)->toBe(ObligationStatus::Dismissed)
        ->and($first->status_changed_by)->toBe($this->helper->id)
        ->and($review->reopened_by)->toBe($this->helper->id)
        ->and($review->reopened_at)->not->toBeNull()
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReopened)->sole()->metadata)
        ->toEqual(['round' => 1, 'obligation_dismissed' => true])
        ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDismissed)->sole()->subject_id)->toBe($first->id);
});

it('shows what was confirmed last time, with the original finding as a hint', function (): void {
    reopen($this->document);

    $this->get(route('households.documents.review', [$this->household, $this->document]))->assertOk()
        ->assertSee('This letter was confirmed before and reopened.')
        ->assertSee('value="2027-01-05"', false)
        ->assertSee('Letterbridge found: 2027-01-15')
        ->assertSee('value="87.12"', false)
        ->assertDontSee('Letterbridge found: 87.12');
});

it('keeps every round when the letter is confirmed again, with one open deadline', function (): void {
    reopen($this->document);
    $this->post(route('households.documents.confirm', [$this->household, $this->document]), bill())->assertRedirect();

    $rounds = Review::query()->orderBy('round')->get();
    $open = Obligation::query()->where('status', ObligationStatus::Open)->sole();

    expect($this->document->refresh()->status)->toBe(DocumentStatus::Confirmed)
        ->and($rounds->pluck('round')->all())->toBe([1, 2])
        ->and($open->review_id)->toBe($rounds[1]->id)
        ->and($open->due_at?->utc()->toDateTimeString())->toBe('2027-01-16 07:59:59')
        ->and($this->document->obligation?->id)->toBe($open->id)
        ->and(Obligation::query()->where('status', ObligationStatus::Dismissed)->count())->toBe(1);

    // Round 1 still holds the wrong date the Helper typed; round 2 accepted the proposal.
    $firstDate = FieldReview::query()->where('review_id', $rounds[0]->id)->where('field', FieldName::DueDate)->sole();
    $secondDate = FieldReview::query()->where('review_id', $rounds[1]->id)->where('field', FieldName::DueDate)->sole();

    expect($firstDate->status)->toBe(ReviewStatus::Corrected)
        ->and(app(DocumentVault::class)->decryptText($this->document->vaultEntry(), $this->document->id, FieldReview::correctionPurpose(FieldName::DueDate), (string) $firstDate->encrypted_correction))->toBe('2027-01-05')
        ->and($secondDate->status)->toBe(ReviewStatus::Accepted)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentConfirmed)->latest('id')->first()?->metadata['round'] ?? null)->toBe(2);
});

it('leaves a done deadline done', function (): void {
    $first = Obligation::query()->sole();
    $this->post(route('households.obligations.done', [$this->household, $first]));

    $this->get(route('households.documents.reopen', [$this->household, $this->document]))
        ->assertSee('Its deadline was marked done and stays done.');
    reopen($this->document);

    expect($first->refresh()->status)->toBe(ObligationStatus::Done)
        ->and($this->document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReopened)->sole()->metadata['obligation_dismissed'] ?? null)->toBeFalse()
        ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDismissed)->count())->toBe(0);
});

it('changes nothing when sent twice', function (): void {
    reopen($this->document);
    reopen($this->document)->assertRedirect(route('households.documents.show', [$this->household, $this->document]));

    expect(ActivityLog::query()->where('action', ActivityAction::DocumentReopened)->count())->toBe(1);
});

it('only reopens confirmed letters', function (): void {
    $waiting = documentAwaitingReview($this->household, "Sample Clinic\nPlease call us.\n");

    $this->get(route('households.documents.reopen', [$this->household, $waiting]))
        ->assertRedirect(route('households.documents.show', [$this->household, $waiting]));
    reopen($waiting);

    expect($waiting->refresh()->status)->toBe(DocumentStatus::NeedsReview)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReopened)->count())->toBe(0);
});

it('is only for Helpers: a Member is refused and sees no link', function (): void {
    $this->actingAs(addToHousehold($this->household, HouseholdRole::Member));

    $this->get(route('households.documents.reopen', [$this->household, $this->document]))->assertForbidden();
    reopen($this->document)->assertForbidden();
    $this->get(route('households.documents.show', [$this->household, $this->document]))->assertOk()
        ->assertDontSee('Reopen for review');

    expect($this->document->refresh()->status)->toBe(DocumentStatus::Confirmed);
});

it('links Helpers to it from a confirmed letter\'s page', function (): void {
    $this->get(route('households.documents.show', [$this->household, $this->document]))->assertOk()
        ->assertSee('href="'.route('households.documents.reopen', [$this->household, $this->document]).'"', false);
});
