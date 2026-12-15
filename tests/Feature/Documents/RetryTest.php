<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Jobs\ReadDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Household;
use App\Reading\ToolFailed;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Household\HouseholdRole;

function failedDocument(Household $household, ReadFailure $reason = ReadFailure::ProcessingError): Document
{
    return Document::factory()->for($household)->create(['status' => DocumentStatus::Failed, 'failure_reason' => $reason]);
}

function retryReadingOf(Document $document): TestResponse
{
    return test()->post(route('households.documents.retry', [$document->household, $document]));
}

it('lets a Helper send a letter that failed on our side to be read again', function (): void {
    Queue::fake();
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = failedDocument($household);

    $this->actingAs($helper);
    retryReadingOf($document)
        ->assertRedirect(route('households.documents.show', [$household, $document]))
        ->assertSessionHas('status', 'We\'ll try reading this letter again.');

    $document->refresh();
    $entry = ActivityLog::query()->where('action', ActivityAction::DocumentReadRetried)->sole();
    expect($document->status)->toBe(DocumentStatus::Uploaded)
        ->and($document->failure_reason)->toBeNull()
        ->and($entry->actor_id)->toBe($helper->id)
        ->and($entry->subject_id)->toBe($document->id)
        ->and($entry->metadata)->toEqual(['previous_reason' => 'processing_error']);
    Queue::assertPushed(ReadDocument::class, fn (ReadDocument $job): bool => $job->document->is($document));
});

it('reads the letter again, this time successfully', function (): void {
    fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => "This time the letter could be read: amount due and the date it is due.\f"]);
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = failedDocument($household);

    $this->actingAs($helper);
    retryReadingOf($document);

    expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->texts()->count())->toBe(1);
});

it('can retry after a real failure, so the first job no longer holds the document\'s queue lock', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = Document::factory()->for($household)->create();

    fakeTools(['pdfinfo' => Process::result('', '', 1)]);
    expect(fn () => ReadDocument::dispatch($document))->toThrow(ToolFailed::class);
    expect($document->refresh()->failure_reason)->toBe(ReadFailure::ProcessingError);

    fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => "This time the letter could be read: amount due and the date it is due.\f"]);
    $this->actingAs($helper);
    retryReadingOf($document);

    expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview);
});

it('refuses a Member with 403 and changes nothing', function (): void {
    Queue::fake();
    [$household] = householdWith(HouseholdRole::Helper);
    $member = addToHousehold($household, HouseholdRole::Member);
    $document = failedDocument($household);

    $this->actingAs($member);
    retryReadingOf($document)->assertForbidden();

    expect($document->refresh()->status)->toBe(DocumentStatus::Failed)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReadRetried)->exists())->toBeFalse();
    Queue::assertNothingPushed();
});

it('does nothing for a letter a retry cannot fix, or one that is not failed', function (DocumentStatus $status, ?ReadFailure $reason): void {
    Queue::fake();
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = Document::factory()->for($household)->create(['status' => $status, 'failure_reason' => $reason]);

    $this->actingAs($helper);
    retryReadingOf($document)
        ->assertRedirect(route('households.documents.show', [$household, $document]))
        ->assertSessionMissing('status');

    expect($document->refresh()->status)->toBe($status)
        ->and($document->failure_reason)->toBe($reason)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReadRetried)->exists())->toBeFalse();
    Queue::assertNothingPushed();
})->with([
    'unreadable' => [DocumentStatus::Failed, ReadFailure::Unreadable],
    'too many pages' => [DocumentStatus::Failed, ReadFailure::TooManyPages],
    'being read' => [DocumentStatus::Reading, null],
    'ready for review' => [DocumentStatus::NeedsReview, null],
]);

it('retries only once when the button is pressed twice', function (): void {
    Queue::fake();
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = failedDocument($household);

    $this->actingAs($helper);
    retryReadingOf($document);
    retryReadingOf($document);

    expect(ActivityLog::query()->where('action', ActivityAction::DocumentReadRetried)->count())->toBe(1);
    Queue::assertPushed(ReadDocument::class, 1);
});

describe('the Try again button', function (): void {
    it('is shown to Helpers for a letter that failed on our side', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $document = failedDocument($household);

        $this->actingAs($helper)
            ->get(route('households.documents.show', [$household, $document]))
            ->assertSee('action="'.route('households.documents.retry', [$household, $document]).'"', false)
            ->assertSee('Try again');
    });

    it('is replaced for Members by a note that a Helper can retry', function (): void {
        [$household] = householdWith(HouseholdRole::Helper);
        $member = addToHousehold($household, HouseholdRole::Member);
        $document = failedDocument($household);

        $this->actingAs($member)
            ->get(route('households.documents.show', [$household, $document]))
            ->assertDontSee('Try again')
            ->assertSee('A Helper in your household can try reading it again.');
    });

    it('is not offered when a new photo or file is needed', function (ReadFailure $reason): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $document = failedDocument($household, $reason);

        $this->actingAs($helper)
            ->get(route('households.documents.show', [$household, $document]))
            ->assertDontSee('Try again')
            ->assertDontSee('A Helper in your household can try');
    })->with([ReadFailure::Unreadable, ReadFailure::TooManyPages]);

    it('arrives with the final status when the page is polling', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $document = failedDocument($household);

        $response = $this->actingAs($helper)->get(route('households.documents.status', [$household, $document, 'shown' => 'reading']));

        expect($response->status())->toBe(286);
        $response->assertSee('Try again');
    });
});
