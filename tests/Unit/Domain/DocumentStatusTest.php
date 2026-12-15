<?php

declare(strict_types=1);

use Letterbridge\Domain\Document\DocumentStatus;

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

it('treats confirmed and failed as final', function (DocumentStatus $final): void {
    foreach (DocumentStatus::cases() as $next) {
        expect($final->canTransitionTo($next))->toBeFalse();
    }
})->with([DocumentStatus::Confirmed, DocumentStatus::Failed]);

it('is being processed only until it waits for a person or fails', function (): void {
    expect(DocumentStatus::Uploaded->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::Reading->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::Extracting->isBeingProcessed())->toBeTrue()
        ->and(DocumentStatus::NeedsReview->isBeingProcessed())->toBeFalse()
        ->and(DocumentStatus::Confirmed->isBeingProcessed())->toBeFalse()
        ->and(DocumentStatus::Failed->isBeingProcessed())->toBeFalse();
});
