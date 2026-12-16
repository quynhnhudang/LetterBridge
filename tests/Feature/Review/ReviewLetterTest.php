<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\FieldReview;
use App\Models\Obligation;
use App\Models\Review;
use App\Vault\DocumentVault;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * The Helper's review: the software proposes, a person checks and confirms,
 * and only then does a letter become a deadline.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->document = documentAwaitingReview($this->household);
    $this->actingAs($this->helper);
});

/**
 * The review form as the bill's proposals fill it, with $changes applied.
 *
 * @param  array<string, string>  $changes
 * @return array<string, string>
 */
function billAnswers(array $changes = []): array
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

function confirmUrl(Document $document): string
{
    return route('households.documents.confirm', [$document->household_id, $document]);
}

function reviewUrl(Document $document): string
{
    return route('households.documents.review', [$document->household_id, $document]);
}

/**
 * What the Helper did with a field in the letter's latest round of review.
 */
function reviewedField(Document $document, FieldName $name): FieldReview
{
    $field = $document->refresh()->latestReview?->fields->firstWhere('field', $name);
    assert($field instanceof FieldReview);

    return $field;
}

describe('the review page', function (): void {
    it('shows each proposal in its field, with the letter text and where each value was found', function (): void {
        $page = $this->get(reviewUrl($this->document))->assertOk();

        $page->assertSee('value="Sample Power Co."', false)
            ->assertSee('value="87.12"', false)
            ->assertSee('value="2027-01-15"', false)
            ->assertSee('<option value="bill" selected>', false)
            ->assertSee('Please pay by the due date.</textarea>', false)
            ->assertSee('<mark id="source-amount"><span class="visually-hidden">Amount to pay: </span>$87.12</mark>', false)
            ->assertSee('href="#source-amount"', false);
    });

    it('flags the proposals that are guesses and says which fields were not found', function (): void {
        $document = documentAwaitingReview($this->household, "Sample Clinic\nPlease call us to book a visit.\n");

        $this->get(reviewUrl($document))->assertOk()
            ->assertSee('Check carefully: this is a guess.')
            ->assertSee('Not found in the letter. Fill it in if the letter has it.');
    });

    it('escapes the letter text and the proposals, so a letter cannot inject HTML', function (): void {
        $document = documentAwaitingReview($this->household, "<b>Evil</b> Co.\n<script>alert(1)</script>\nAmount due: \$5.00\n");

        $html = (string) $this->get(reviewUrl($document))->assertOk()->getContent();

        expect($html)->not->toContain('<script>alert(1)</script>')
            ->and($html)->not->toContain('<b>Evil</b>')
            ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
            ->and($html)->toContain('value="&lt;b&gt;Evil&lt;/b&gt; Co."');
    });

    it('is only for Helpers: a Member is refused', function (): void {
        $this->actingAs(addToHousehold($this->household, HouseholdRole::Member));

        $this->get(reviewUrl($this->document))->assertForbidden();
        $this->post(confirmUrl($this->document), billAnswers())->assertForbidden();

        expect(Obligation::count())->toBe(0)
            ->and($this->document->refresh()->status)->toBe(DocumentStatus::NeedsReview);
    });

    it('sends the Helper back to the document page once there is nothing to review', function (): void {
        $this->document->forceFill(['status' => DocumentStatus::Confirmed])->save();

        $this->get(reviewUrl($this->document))
            ->assertRedirect(route('households.documents.show', [$this->household, $this->document]));
    });

    it('links Helpers to the review from the document page, and tells Members a Helper will check', function (): void {
        $show = route('households.documents.show', [$this->household, $this->document]);

        $this->get($show)->assertOk()->assertSee('href="'.reviewUrl($this->document).'"', false);

        $this->actingAs(addToHousehold($this->household, HouseholdRole::Member));
        $this->get($show)->assertOk()
            ->assertDontSee(reviewUrl($this->document))
            ->assertSee('A Helper in your household will check what was found.');
    });
});

describe('confirming', function (): void {
    it('creates the deadline, records each field as accepted, and marks the letter confirmed', function (): void {
        $this->post(confirmUrl($this->document), billAnswers())
            ->assertRedirect(route('households.documents.show', [$this->household, $this->document]))
            ->assertSessionHas('status', 'Confirmed. The deadline is saved.');

        $obligation = Obligation::query()->sole();

        expect($this->document->refresh()->status)->toBe(DocumentStatus::Confirmed)
            ->and($obligation->household_id)->toBe($this->household->id)
            ->and($obligation->document_id)->toBe($this->document->id)
            ->and($obligation->counterparty?->name)->toBe('Sample Power Co.')
            ->and($obligation->amount_cents)->toBe(8712)
            ->and($obligation->account_last4)->toBe('0093')
            ->and($obligation->status)->toBe(ObligationStatus::Open)
            ->and($obligation->confirmed_by)->toBe($this->helper->id);

        $review = Review::query()->sole();
        expect($review->round)->toBe(1)
            ->and($review->confirmed_by)->toBe($this->helper->id)
            ->and($obligation->review_id)->toBe($review->id);

        foreach (FieldName::cases() as $name) {
            $field = reviewedField($this->document, $name);
            expect($field->status)->toBe(ReviewStatus::Accepted)
                ->and($field->encrypted_correction)->toBeNull();
        }

        expect(ActivityLog::query()->where('action', ActivityAction::DocumentConfirmed)->sole()->metadata)
            ->toEqual(['round' => 1, 'fields_corrected' => 0, 'obligation_id' => $obligation->id]);
    });

    it('sets the deadline to the end of the due day in the household\'s time zone', function (): void {
        $this->post(confirmUrl($this->document), billAnswers());

        // 23:59:59 on January 15 in Los Angeles (UTC-8) is 07:59:59 UTC the next day.
        expect(Obligation::query()->sole()->due_at?->utc()->toDateTimeString())->toBe('2027-01-16 07:59:59');
    });

    it('stores a corrected value encrypted, and counts it as a correction', function (): void {
        $this->post(confirmUrl($this->document), billAnswers(['amount' => '$90', 'due_date' => '2027-01-20']));

        $amount = reviewedField($this->document, FieldName::Amount);
        $correction = app(DocumentVault::class)->decryptText(
            $this->document->vaultEntry(),
            $this->document->id,
            FieldReview::correctionPurpose(FieldName::Amount),
            (string) $amount->encrypted_correction,
        );

        expect($amount->status)->toBe(ReviewStatus::Corrected)
            ->and($amount->encrypted_correction)->toStartWith('t1:')->not->toContain('90.00')
            ->and($correction)->toBe('90.00')
            ->and(Obligation::query()->sole()->amount_cents)->toBe(9000)
            ->and(ActivityLog::query()->where('action', ActivityAction::DocumentConfirmed)->sole()->metadata['fields_corrected'] ?? null)->toBe(2);
    });

    it('treats the same amount written differently as accepted', function (): void {
        $this->post(confirmUrl($this->document), billAnswers(['amount' => '$87.12']));

        expect(reviewedField($this->document, FieldName::Amount)->status)->toBe(ReviewStatus::Accepted);
    });

    it('records a value the Helper filled in where nothing was found', function (): void {
        $document = documentAwaitingReview($this->household, "Sample Clinic\nPlease call us to book a visit.\n");

        $this->post(confirmUrl($document), [
            'document_type' => 'appointment',
            'counterparty' => 'Sample Clinic',
            'account_reference' => 'mrn 55-01ab',
        ])->assertRedirect();

        $field = reviewedField($document, FieldName::AccountReference);

        expect($field->status)->toBe(ReviewStatus::Corrected)
            ->and($document->extraction?->fields->firstWhere('field', FieldName::AccountReference))->toBeNull()
            ->and(Obligation::query()->sole()->account_last4)->toBe('01AB')
            ->and(Obligation::query()->sole()->amount_cents)->toBeNull()
            ->and(Obligation::query()->sole()->due_at)->toBeNull();
    });

    it('reuses the household\'s saved sender for later letters from them', function (): void {
        $second = documentAwaitingReview($this->household);

        $this->post(confirmUrl($this->document), billAnswers());
        $this->post(confirmUrl($second), billAnswers());

        expect(Counterparty::count())->toBe(1)
            ->and(Obligation::count())->toBe(2);
    });

    it('creates only one deadline when confirm is sent twice', function (): void {
        $this->post(confirmUrl($this->document), billAnswers());
        $this->post(confirmUrl($this->document), billAnswers(['amount' => '1.00']))
            ->assertRedirect()
            ->assertSessionMissing('status');

        expect(Obligation::count())->toBe(1)
            ->and(Obligation::query()->sole()->amount_cents)->toBe(8712)
            ->and(ActivityLog::query()->where('action', ActivityAction::DocumentConfirmed)->count())->toBe(1);
    });

    it('changes nothing if any part of saving fails', function (): void {
        // The activity entry is written last, so failing there proves everything before it is undone.
        ActivityLog::creating(function (ActivityLog $entry): void {
            if ($entry->action === ActivityAction::DocumentConfirmed) {
                throw new RuntimeException('Simulated failure.');
            }
        });

        $this->post(confirmUrl($this->document), billAnswers())->assertServerError();

        expect($this->document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
            ->and(Review::count())->toBe(0)
            ->and(FieldReview::count())->toBe(0)
            ->and(Obligation::count())->toBe(0)
            ->and(Counterparty::count())->toBe(0)
            ->and(ActivityLog::query()->where('action', ActivityAction::DocumentConfirmed)->count())->toBe(0);
    });

    it('rejects values that cannot be right, with plain-language messages', function (array $changes, string $field, string $message): void {
        $this->from(reviewUrl($this->document))
            ->post(confirmUrl($this->document), billAnswers($changes))
            ->assertRedirect(reviewUrl($this->document))
            ->assertSessionHasErrors([$field => $message]);

        expect(Obligation::count())->toBe(0);
    })->with([
        'negative amount' => [['amount' => '-5'], 'amount', 'Enter an amount like 1,234.56, with no minus sign.'],
        'impossible date' => [['due_date' => '2027-02-30'], 'due_date', 'Enter the date as year, month and day.'],
        'unknown type' => [['document_type' => 'spaceship'], 'document_type', 'The selected document type is invalid.'],
        'no sender' => [['counterparty' => ' '], 'counterparty', 'Enter who sent the letter.'],
    ]);

    it('shows the confirmed deadline on the document page', function (): void {
        $this->post(confirmUrl($this->document), billAnswers());

        $this->get(route('households.documents.show', [$this->household, $this->document]))->assertOk()
            ->assertSee('Checked and confirmed.')
            ->assertSee('$87.12')
            ->assertSee('due January 15, 2027');
    });
});
