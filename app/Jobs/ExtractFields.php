<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Document;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\Attributes\UniqueFor;
use Letterbridge\Domain\Document\DocumentStatus;

/**
 * Proposes the fields of a letter (amount, due date, sender...) from its
 * text. Phase 2A has no extraction yet, so it only moves the document on to
 * "needs review"; Phase 2B adds the rule-based extractor here.
 */
#[Tries(3)]
#[Backoff(10, 60)]
#[DeleteWhenMissingModels]
#[UniqueFor(1200)]
final class ExtractFields implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(public Document $document) {}

    public function uniqueId(): string
    {
        return $this->document->id;
    }

    public function handle(): void
    {
        $this->document->transitionTo(DocumentStatus::NeedsReview);
    }
}
