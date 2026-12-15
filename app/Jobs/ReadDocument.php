<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\DocumentText;
use App\Models\HouseholdMember;
use App\Reading\DocumentReader;
use App\Reading\Ocr;
use App\Reading\PageText;
use App\Reading\ReadMethod;
use App\Reading\TooManyPages;
use App\Vault\DocumentVault;
use Illuminate\Container\Attributes\Config;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\FailOnTimeout;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Throwable;

/**
 * Reads the text of an uploaded document, stores it encrypted, and hands the
 * document on to extraction.
 *
 * Safe to run more than once: it only starts from "uploaded" (or "reading",
 * when an earlier attempt stopped part-way), the pages are replaced rather
 * than added, and every status change is conditional on the current status.
 *
 * Timing: the job is stopped after 5 minutes (10 pages of OCR take well
 * under that). The database queue's retry_after must be longer, so a job
 * that is still running is never handed to a second worker.
 */
#[Tries(3)]
#[Backoff(10, 60)]
#[Timeout(300)]
#[FailOnTimeout]
#[DeleteWhenMissingModels]
#[UniqueFor(1200)]
final class ReadDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public Document $document) {}

    public function uniqueId(): string
    {
        return $this->document->id;
    }

    public function handle(
        DocumentReader $reader,
        DocumentVault $vault,
        ActivityLogger $activity,
        #[Config('letterbridge.reading.min_words')] int $minWords,
    ): void {
        $document = $this->document;
        $resuming = $document->status === DocumentStatus::Reading;

        if (! $resuming && ! $document->transitionTo(DocumentStatus::Reading)) {
            return;
        }

        $languages = Ocr::languagesFor(
            $document->household->members->map(fn (HouseholdMember $member) => $member->language),
        );

        try {
            $pages = $reader->read($document, $languages);
        } catch (TooManyPages) {
            $this->markFailed($document, ReadFailure::TooManyPages, $activity);

            return;
        }

        $words = array_sum(array_map(fn (PageText $page): int => $page->words, $pages));

        if ($words < $minWords) {
            $this->markFailed($document, ReadFailure::Unreadable, $activity);

            return;
        }

        $stored = DB::transaction(function () use ($document, $pages, $words, $vault, $activity): bool {
            if (! $document->transitionTo(DocumentStatus::Extracting, ['page_count' => count($pages)])) {
                return false;
            }

            $document->texts()->delete();

            foreach ($pages as $page) {
                $document->texts()->create([
                    'page' => $page->page,
                    'method' => $page->method,
                    'encrypted_text' => $vault->encryptText($document->vaultEntry(), $document->id, DocumentText::purpose($page->page), $page->text),
                    'word_count' => $page->words,
                ]);
            }

            // Counts only: never any of the text.
            $activity->record(ActivityAction::DocumentRead, $document->household_id, $document, [
                'pages' => count($pages),
                'ocr_pages' => count(array_filter($pages, fn (PageText $page): bool => $page->method === ReadMethod::Ocr)),
                'words' => $words,
            ]);

            return true;
        });

        if ($stored) {
            ExtractFields::dispatch($document);
        }
    }

    /**
     * Called once the job has used all its attempts, or timed out. Records a
     * generic reason; the log gets only the document ID and the exception's
     * class, because messages from lower layers could contain data.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Reading a document failed.', [
            'document_id' => $this->document->id,
            'exception' => $exception === null ? null : $exception::class,
        ]);

        $this->markFailed($this->document->refresh(), ReadFailure::ProcessingError, app(ActivityLogger::class));
    }

    private function markFailed(Document $document, ReadFailure $reason, ActivityLogger $activity): void
    {
        DB::transaction(function () use ($document, $reason, $activity): void {
            if ($document->transitionTo(DocumentStatus::Failed, ['failure_reason' => $reason])) {
                $activity->record(ActivityAction::DocumentReadFailed, $document->household_id, $document, [
                    'reason' => $reason->value,
                ]);
            }
        });
    }
}
