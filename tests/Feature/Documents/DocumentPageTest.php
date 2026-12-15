<?php

declare(strict_types=1);

use App\Models\Document;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Household\HouseholdRole;

function statusUrl(Document $document, ?string $shown = null): string
{
    return route('households.documents.status', array_filter([$document->household, $document, 'shown' => $shown]));
}

it('shows any member the letter\'s details and status in a region screen readers announce', function (HouseholdRole $role): void {
    [$household, $user] = householdWith($role);
    $document = Document::factory()->for($household)->create(['original_name' => 'Gas bill.pdf', 'status' => DocumentStatus::Reading]);

    $this->actingAs($user)
        ->get(route('households.documents.show', [$household, $document]))
        ->assertOk()
        ->assertSee('<title>Letter · ', false)
        ->assertSee('Gas bill.pdf')
        ->assertSee(route('households.documents.download', [$household, $document]))
        ->assertSee('<div aria-live="polite" aria-atomic="true">', false)
        ->assertSee('Reading your letter…');
})->with([HouseholdRole::Helper, HouseholdRole::Member]);

it('polls for news every 2 seconds while the letter is being processed, with a Refresh link for no JavaScript', function (DocumentStatus $status): void {
    [$household, $user] = householdWith();
    $document = Document::factory()->for($household)->create(['status' => $status]);

    $this->actingAs($user)
        ->get(route('households.documents.show', [$household, $document]))
        ->assertSee('hx-get="'.e(statusUrl($document, $status->value)).'"', false)
        ->assertSee('hx-trigger="every 2s"', false)
        ->assertSee('<noscript>', false);
})->with([DocumentStatus::Uploaded, DocumentStatus::Reading, DocumentStatus::Extracting]);

it('does not poll once processing has ended', function (DocumentStatus $status): void {
    [$household, $user] = householdWith();
    $document = Document::factory()->for($household)->create(['status' => $status, 'page_count' => 2]);

    $this->actingAs($user)
        ->get(route('households.documents.show', [$household, $document]))
        ->assertDontSee('hx-get', false)
        ->assertDontSee('<noscript>', false);
})->with([DocumentStatus::NeedsReview, DocumentStatus::Confirmed, DocumentStatus::Failed]);

describe('the status fragment', function (): void {
    beforeEach(function (): void {
        [$this->household, $this->user] = householdWith(HouseholdRole::Member);
        $this->actingAs($this->user);
    });

    it('answers 204 with nothing to swap while the status is unchanged', function (): void {
        $document = Document::factory()->for($this->household)->create(['status' => DocumentStatus::Reading]);

        $this->get(statusUrl($document, 'reading'))->assertNoContent();
    });

    it('sends the new status, still polling, when it changed but processing goes on', function (): void {
        $document = Document::factory()->for($this->household)->create(['status' => DocumentStatus::Extracting]);

        $this->get(statusUrl($document, 'reading'))
            ->assertOk()
            ->assertSee('Looking for dates and amounts…')
            ->assertSee('hx-get="'.e(statusUrl($document, 'extracting')).'"', false)
            ->assertDontSee('<html', false);
    });

    it('answers 286, which tells htmx to stop polling, with the final message', function (DocumentStatus $status, ?ReadFailure $reason, string $message): void {
        $document = Document::factory()->for($this->household)->create(['status' => $status, 'failure_reason' => $reason, 'page_count' => 2]);

        $response = $this->get(statusUrl($document, 'reading'));

        expect($response->status())->toBe(286);
        $response->assertSee($message, false)->assertDontSee('hx-get', false);
    })->with([
        'ready' => [DocumentStatus::NeedsReview, null, 'Ready for review. We read 2 pages.'],
        'unreadable' => [DocumentStatus::Failed, ReadFailure::Unreadable, 'We couldn&#039;t read this letter. Try a new photo'],
        'too many pages' => [DocumentStatus::Failed, ReadFailure::TooManyPages, 'This file has more than 10 pages'],
        'our error' => [DocumentStatus::Failed, ReadFailure::ProcessingError, 'Something went wrong on our side'],
    ]);
});

it('labels each letter\'s status on the household page and links to its page', function (): void {
    [$household, $user] = householdWith();
    $document = Document::factory()->for($household)->create(['status' => DocumentStatus::NeedsReview]);

    $this->actingAs($user)
        ->get(route('households.show', $household))
        ->assertSee(route('households.documents.show', [$household, $document]))
        ->assertSee('Ready for review');
});
