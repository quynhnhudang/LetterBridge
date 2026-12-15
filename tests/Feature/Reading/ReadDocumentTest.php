<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Jobs\ExtractFields;
use App\Jobs\ReadDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentText;
use App\Reading\ToolFailed;
use App\Vault\DocumentVault;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Queue;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

const PAGE_ONE = 'Sample Utility Co. FICTIONAL TEST LETTER. Account TEST-0000-0000. Amount due: $123.45.';
const PAGE_TWO = 'Please pay by December 22 to avoid a late fee. Thank you for being a customer.';

function decryptedPages(Document $document): array
{
    $vault = app(DocumentVault::class);

    return $document->texts()->get()
        ->map(fn (DocumentText $text): string => $vault->decryptText($document->vaultEntry(), $document->id, DocumentText::purpose($text->page), $text->encrypted_text))
        ->all();
}

/**
 * Collects everything written to the application log during the test.
 *
 * @return ArrayObject<int, string>
 */
function captureLog(): ArrayObject
{
    $lines = new ArrayObject;
    Event::listen(MessageLogged::class, function (MessageLogged $event) use ($lines): void {
        $lines[] = $event->message.' '.json_encode($event->context);
    });

    return $lines;
}

it('reads, stores the text encrypted, and moves the document on to review', function (): void {
    fakeTools(['pdfinfo' => "Pages: 2\n", 'pdftotext' => PAGE_ONE."\f".PAGE_TWO."\f"]);
    $document = Document::factory()->create();

    ReadDocument::dispatch($document);

    $document->refresh();
    expect($document->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->page_count)->toBe(2)
        ->and($document->failure_reason)->toBeNull()
        ->and(decryptedPages($document))->toBe([PAGE_ONE, PAGE_TWO])
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentRead)->sole()->metadata)
        ->toEqual(['pages' => 2, 'ocr_pages' => 0, 'words' => 23]);
});

it('queues extraction only after the text is stored', function (): void {
    Queue::fake([ExtractFields::class]);
    fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => PAGE_ONE."\f"]);
    $document = Document::factory()->create();

    ReadDocument::dispatch($document);

    expect($document->refresh()->status)->toBe(DocumentStatus::Extracting)
        ->and($document->texts()->count())->toBe(1);
    Queue::assertPushed(ExtractFields::class, fn (ExtractFields $job): bool => $job->document->is($document));
});

it('asks OCR for the languages of the household\'s members', function (): void {
    fakeTools(['tesseract' => PAGE_ONE]);
    [$household] = householdWith();
    $member = addToHousehold($household, HouseholdRole::Member);
    $household->memberFor($member)?->update(['language' => Language::Vietnamese]);
    $document = Document::factory()->for($household)->create(['mime' => 'image/jpeg']);

    ReadDocument::dispatch($document);

    Process::assertRan(fn ($process): bool => ran('tesseract')($process) && in_array('eng+vie', $process->command, true));
    expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview);
});

it('marks a letter with almost no readable text as unreadable', function (): void {
    fakeTools(['tesseract' => "~ , . | ' -\n we\n"]);
    $document = Document::factory()->create(['mime' => 'image/png']);

    ReadDocument::dispatch($document);

    $document->refresh();
    expect($document->status)->toBe(DocumentStatus::Failed)
        ->and($document->failure_reason)->toBe(ReadFailure::Unreadable)
        ->and($document->texts()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentReadFailed)->sole()->metadata)
        ->toEqual(['reason' => 'unreadable']);
});

it('refuses a PDF over the page limit', function (): void {
    fakeTools(['pdfinfo' => "Pages: 40\n"]);
    $document = Document::factory()->create();

    ReadDocument::dispatch($document);

    expect($document->refresh()->status)->toBe(DocumentStatus::Failed)
        ->and($document->failure_reason)->toBe(ReadFailure::TooManyPages);
});

describe('running more than once', function (): void {
    it('gives the same result when run twice', function (): void {
        fakeTools(['pdfinfo' => "Pages: 2\n", 'pdftotext' => PAGE_ONE."\f".PAGE_TWO."\f"]);
        $document = Document::factory()->create();

        ReadDocument::dispatchSync($document);
        ReadDocument::dispatchSync($document->fresh());

        expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
            ->and(decryptedPages($document))->toBe([PAGE_ONE, PAGE_TWO])
            ->and(ActivityLog::query()->where('action', ActivityAction::DocumentRead)->count())->toBe(1);
        Process::assertRanTimes(ran('pdftotext'), 1);
    });

    it('does nothing for a document that is already past reading', function (DocumentStatus $status): void {
        fakeTools([]);
        $document = Document::factory()->create(['status' => $status]);

        ReadDocument::dispatchSync($document);

        expect($document->refresh()->status)->toBe($status);
        Process::assertNothingRan();
    })->with([DocumentStatus::Extracting, DocumentStatus::NeedsReview, DocumentStatus::Confirmed, DocumentStatus::Failed]);

    it('leaves the document reading when a tool fails, so a retry can finish it', function (): void {
        fakeTools(['pdfinfo' => Process::result('', '', 1)]);
        $document = Document::factory()->create();

        expect(fn () => app()->call([new ReadDocument($document), 'handle']))->toThrow(ToolFailed::class);
        expect($document->refresh()->status)->toBe(DocumentStatus::Reading)
            ->and($document->texts()->count())->toBe(0);

        // The retry finds the document still reading, replaces any pages, and finishes.
        $document->texts()->create(['page' => 1, 'method' => 'pdf_text', 'encrypted_text' => 't1:stale', 'word_count' => 0]);
        fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => PAGE_ONE."\f"]);

        ReadDocument::dispatchSync($document->fresh());

        expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
            ->and(decryptedPages($document))->toBe([PAGE_ONE]);
    });

    it('is queued only once per document', function (): void {
        Queue::fake();
        $document = Document::factory()->create();

        ReadDocument::dispatch($document);
        ReadDocument::dispatch($document);

        Queue::assertPushed(ReadDocument::class, 1);
    });

    it('only changes a status that has not changed since the model was loaded', function (): void {
        $document = Document::factory()->create();
        $stale = Document::findOrFail($document->id);

        // Another worker reads the document and it fails...
        expect($document->transitionTo(DocumentStatus::Reading))->toBeTrue()
            ->and($document->transitionTo(DocumentStatus::Failed))->toBeTrue()
            // ...so a copy loaded earlier, still "uploaded", must not restart it,
            ->and($stale->transitionTo(DocumentStatus::Reading))->toBeFalse()
            // and the rules refuse moves that skip steps.
            ->and(Document::factory()->create()->transitionTo(DocumentStatus::Confirmed))->toBeFalse()
            ->and($document->refresh()->status)->toBe(DocumentStatus::Failed);
    });
});

describe('when reading fails for good', function (): void {
    it('records a processing error and logs only the document ID and exception class', function (): void {
        $log = captureLog();
        $document = Document::factory()->create(['status' => DocumentStatus::Reading]);

        (new ReadDocument($document))->failed(new RuntimeException('Account TEST-0000-0000 could not be parsed'));

        expect($document->refresh()->status)->toBe(DocumentStatus::Failed)
            ->and($document->failure_reason)->toBe(ReadFailure::ProcessingError)
            ->and($log->getArrayCopy())->toBe([
                'Reading a document failed. '.json_encode(['document_id' => $document->id, 'exception' => RuntimeException::class]),
            ]);
    });

    it('does not overwrite a document that already finished', function (): void {
        $document = Document::factory()->create(['status' => DocumentStatus::NeedsReview]);

        (new ReadDocument($document))->failed(new RuntimeException('late failure'));

        expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview);
    });

    it('never writes the letter\'s text to the log, on success or failure', function (): void {
        $log = captureLog();
        fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => PAGE_ONE."\f"]);
        ReadDocument::dispatch(Document::factory()->create());

        fakeTools(['tesseract' => Process::result(PAGE_ONE, PAGE_ONE, 1)]);
        $failing = Document::factory()->create(['mime' => 'image/png']);
        try {
            ReadDocument::dispatch($failing);
        } catch (ToolFailed $e) {
            // The sync queue calls failed() and then rethrows: report it as the worker would.
            report($e);
        }

        expect($failing->refresh()->failure_reason)->toBe(ReadFailure::ProcessingError)
            ->and($log->getArrayCopy())->toHaveCount(2)
            ->and(implode("\n", $log->getArrayCopy()))->not->toContain('TEST-0000')->not->toContain('Sample Utility');
    });
});
