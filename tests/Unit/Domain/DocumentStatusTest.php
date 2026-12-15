<?php

declare(strict_types=1);

use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;

it('moves forward one step at a time through the pipeline', function (DocumentStatus $from, DocumentStatus $to): void {
    expect($from->canTransitionTo($to))->toBeTrue();
})->with([
    'start reading' => [DocumentStatus::Uploaded, DocumentStatus::Reading],
    'start extracting' => [DocumentStatus::Reading, DocumentStatus::Extracting],
    'wait for review' => [DocumentStatus::Extracting, DocumentStatus::NeedsReview],
    'confirm' => [DocumentStatus::NeedsReview, DocumentStatus::Confirmed],
]);

it('can fail at any step before review', function (DocumentStatus $from): void {
    expect($from->canTransitionTo(DocumentStatus::Failed))->toBeTrue();
})->with([DocumentStatus::Uploaded, DocumentStatus::Reading, DocumentStatus::Extracting]);

it('never moves backwards, skips a step, or stays put', function (DocumentStatus $from, DocumentStatus $to): void {
    expect($from->canTransitionTo($to))->toBeFalse();
})->with([
    'reading again' => [DocumentStatus::Reading, DocumentStatus::Reading],
    'back to uploaded' => [DocumentStatus::Reading, DocumentStatus::Uploaded],
    'skip reading' => [DocumentStatus::Uploaded, DocumentStatus::Extracting],
    'skip review' => [DocumentStatus::Extracting, DocumentStatus::Confirmed],
    'fail after review started' => [DocumentStatus::NeedsReview, DocumentStatus::Failed],
    'back from review' => [DocumentStatus::NeedsReview, DocumentStatus::Reading],
]);

it('lets a confirmed document go back only to needs review, to be reopened', function (): void {
    foreach (DocumentStatus::cases() as $next) {
        expect(DocumentStatus::Confirmed->canTransitionTo($next))->toBe($next === DocumentStatus::NeedsReview);
    }
});

it('lets a failed document go back only to uploaded, to be read again', function (): void {
    foreach (DocumentStatus::cases() as $next) {
        expect(DocumentStatus::Failed->canTransitionTo($next))->toBe($next === DocumentStatus::Uploaded);
    }
});

it('allows a retry only after a failure on our side', function (DocumentStatus $status, ?ReadFailure $reason, bool $allowed): void {
    expect($status->canRetry($reason))->toBe($allowed);
})->with([
    'our error' => [DocumentStatus::Failed, ReadFailure::ProcessingError, true],
    'unreadable: needs a new photo' => [DocumentStatus::Failed, ReadFailure::Unreadable, false],
    'too many pages: needs another file' => [DocumentStatus::Failed, ReadFailure::TooManyPages, false],
    'failed with no reason recorded' => [DocumentStatus::Failed, null, false],
    'not failed' => [DocumentStatus::NeedsReview, ReadFailure::ProcessingError, false],
]);

it('is being processed only until it waits for a person or fails', function (): void {
    expect(DocumentStatus::Uploaded->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::Reading->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::Extracting->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::NeedsReview->isBeingProcessed())->toBeFalse()
        ->and(DocumentStatus::Confirmed->isBeingProcessed())->toBeFalse()
        ->and(DocumentStatus::Failed->isBeingProcessed())->toBeFalse();
});
