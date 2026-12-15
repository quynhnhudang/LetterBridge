<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Jobs\ExtractFields;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\DocumentText;
use App\Models\ExtractedField;
use App\Models\Household;
use App\Reading\ReadMethod;
use App\Vault\DocumentVault;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;

const BILL_TEXT = "Sample Power Co. - FICTIONAL TEST LETTER\nAccount number: SPC-4821-0093\nAmount due: \$87.12\nDue date: January 15, 2027\nPlease pay by the due date.\n";

/**
 * A document that has been read and is waiting for extraction.
 */
function documentReadAs(string $text, ?Household $household = null, ?string $createdAt = null): Document
{
    $document = Document::factory()->for($household ?? Household::factory()->create(['timezone' => 'America/Los_Angeles']))
        ->create(['status' => DocumentStatus::Extracting]);

    if ($createdAt !== null) {
        $document->forceFill(['created_at' => $createdAt])->save();
    }

    $document->texts()->create([
        'page' => 1,
        'method' => ReadMethod::PdfText,
        'encrypted_text' => app(DocumentVault::class)->encryptText($document->vaultEntry(), $document->id, DocumentText::purpose(1), $text),
        'word_count' => 20,
    ]);

    return $document;
}

/**
 * @return array<string, string>
 */
function proposedValues(Document $document): array
{
    $vault = app(DocumentVault::class);
    $values = [];

    foreach ($document->refresh()->extraction?->fields ?? [] as $field) {
        $values[$field->field->value] = $vault->decryptText($document->vaultEntry(), $document->id, ExtractedField::valuePurpose($field->field), $field->encrypted_value);
    }

    return $values;
}

it('stores encrypted proposals with their sources and moves the document on to review', function (): void {
    $document = documentReadAs(BILL_TEXT);

    ExtractFields::dispatch($document);

    expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->extraction?->extractor)->toBe('rules-v1')
        ->and(proposedValues($document))->toBe([
            'document_type' => 'bill',
            'counterparty' => 'Sample Power Co.',
            'amount' => '87.12',
            'due_date' => '2027-01-15',
            'account_reference' => 'SPC-4821-0093',
            'action_required' => 'Please pay by the due date.',
        ]);

    $amount = $document->extraction?->fields->firstWhere('field', FieldName::Amount);
    expect($amount?->status)->toBe(ReviewStatus::Proposed)
        ->and($amount?->confidence)->toBe(Confidence::High)
        ->and(substr(BILL_TEXT, (int) $amount?->source_start, (int) $amount?->source_end - (int) $amount?->source_start))->toBe('$87.12')
        ->and(DB::table('extracted_fields')->pluck('encrypted_value')->implode(' '))->not->toContain('87.12')->not->toContain('SPC-4821');
});

it('records counts, never values, in the activity log', function (): void {
    $document = documentReadAs(BILL_TEXT);

    ExtractFields::dispatch($document);

    expect(ActivityLog::query()->where('action', ActivityAction::DocumentExtracted)->sole()->metadata)
        // The type and the sender are guesses, so they are flagged.
        ->toEqual(['fields' => 6, 'flagged' => 3]);
});

it('reads a date without a year from the day the letter arrived in the household\'s time zone', function (): void {
    // 03:00 UTC on December 1 is still November 30 in Los Angeles.
    $document = documentReadAs("Sample Co.\nDue November 30.\n", createdAt: '2026-12-01 03:00:00');

    ExtractFields::dispatch($document);

    expect(proposedValues($document)['due_date'])->toBe('2026-11-30');
});

it('replaces earlier proposals when run again, and does nothing once the document has moved on', function (): void {
    $document = documentReadAs(BILL_TEXT);
    ExtractFields::dispatchSync($document);

    ExtractFields::dispatchSync($document->fresh());
    expect(ExtractedField::query()->count())->toBe(6);

    $document->refresh()->forceFill(['status' => DocumentStatus::Extracting])->save();
    ExtractFields::dispatchSync($document->fresh());
    expect(ExtractedField::query()->count())->toBe(6)
        ->and(ActivityLog::query()->where('action', ActivityAction::DocumentExtracted)->count())->toBe(2);
});

it('fails the letter with our processing error after its last attempt, logging only the ID and class', function (): void {
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = $event->message.' '.json_encode($event->context);
    });
    $document = documentReadAs(BILL_TEXT);

    (new ExtractFields($document))->failed(new RuntimeException('Amount due: $87.12'));

    expect($document->refresh()->status)->toBe(DocumentStatus::Failed)
        ->and($document->failure_reason)->toBe(ReadFailure::ProcessingError)
        ->and($document->status->canRetry($document->failure_reason))->toBeTrue()
        ->and($lines)->toBe(['Extracting fields from a document failed. '.json_encode(['document_id' => $document->id, 'exception' => RuntimeException::class])]);
});
