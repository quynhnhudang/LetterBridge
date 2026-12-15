<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\DocumentText;
use App\Models\ExtractedField;
use App\Vault\DocumentVault;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Extraction\LetterText;
use Letterbridge\Domain\Extraction\ProposedField;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Extraction\RuleBasedExtractor;
use Throwable;

/**
 * Proposes the fields of a letter (type, sender, amount, due date, account,
 * action) from its stored text with the rule-based extractor, stores the
 * proposals encrypted, and moves the document on to "needs review".
 *
 * Like ReadDocument it is safe to run twice: it only works on a document
 * that is still "extracting", and it replaces earlier proposals.
 */
#[Tries(3)]
#[Backoff(10, 60)]
#[Timeout(60)]
#[DeleteWhenMissingModels]
#[UniqueFor(1200)]
final class ExtractFields implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Stored with each extraction, so proposals can be traced to the rules that made them. */
    public const string EXTRACTOR = 'rules-v1';

    public function __construct(public Document $document) {}

    public function uniqueId(): string
    {
        return $this->document->id;
    }

    public function handle(DocumentVault $vault, RuleBasedExtractor $extractor, ActivityLogger $activity): void
    {
        $document = $this->document;

        if ($document->status !== DocumentStatus::Extracting) {
            return;
        }

        $pages = [];
        foreach ($document->texts as $text) {
            $pages[$text->page] = $vault->decryptText($document->vaultEntry(), $document->id, DocumentText::purpose($text->page), $text->encrypted_text);
        }

        $timezone = $document->household->timezone;
        $result = $extractor->extract(
            new LetterText($pages),
            $document->created_at->timezone($timezone)->format('Y-m-d'),
            $timezone,
        );

        DB::transaction(function () use ($document, $result, $vault, $activity): void {
            if (! $document->transitionTo(DocumentStatus::NeedsReview)) {
                return;
            }

            $document->extraction()->delete();
            $extraction = $document->extraction()->create(['extractor' => self::EXTRACTOR]);

            foreach ($result->fields() as $proposal) {
                $extraction->fields()->create([
                    'field' => $proposal->field,
                    'encrypted_value' => $vault->encryptText($document->vaultEntry(), $document->id, ExtractedField::valuePurpose($proposal->field), $proposal->value),
                    'confidence' => $proposal->confidence,
                    'source_page' => $proposal->source?->page,
                    'source_start' => $proposal->source?->start,
                    'source_end' => $proposal->source?->end,
                    'status' => ReviewStatus::Proposed,
                ]);
            }

            // Counts only: never a value.
            $activity->record(ActivityAction::DocumentExtracted, $document->household_id, $document, [
                'fields' => count($result->fields()),
                'flagged' => count(array_filter($result->fields(), fn (ProposedField $field): bool => $field->confidence->needsReview())),
            ]);
        });
    }

    /**
     * After the last attempt: the letter fails with our processing error, so
     * a Helper can try again. The log gets only the document ID and the class.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Extracting fields from a document failed.', [
            'document_id' => $this->document->id,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        $document = $this->document->refresh();
        $activity = app(ActivityLogger::class);

        DB::transaction(function () use ($document, $activity): void {
            if ($document->transitionTo(DocumentStatus::Failed, ['failure_reason' => ReadFailure::ProcessingError])) {
                $activity->record(ActivityAction::DocumentReadFailed, $document->household_id, $document, [
                    'reason' => ReadFailure::ProcessingError->value,
                ]);
            }
        });
    }
}
