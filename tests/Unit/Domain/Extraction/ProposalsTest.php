<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\ExtractionResult;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\InvalidValue;
use Letterbridge\Domain\Extraction\LetterText;
use Letterbridge\Domain\Extraction\ProposedField;
use Letterbridge\Domain\Extraction\SourceSpan;

it('flags everything but high confidence for a closer look', function (): void {
    expect(Confidence::High->needsReview())->toBeFalse()
        ->and(Confidence::Medium->needsReview())->toBeTrue()
        ->and(Confidence::Low->needsReview())->toBeTrue();
});

it('rejects a source span that is empty, backwards or before page 1', function (int $page, int $start, int $end): void {
    new SourceSpan($page, $start, $end);
})->with([
    'empty' => [1, 5, 5],
    'backwards' => [1, 9, 5],
    'page 0' => [0, 0, 5],
    'negative start' => [1, -1, 5],
])->throws(InvalidValue::class);

it('keeps one proposal per field and lists them in a fixed order', function (): void {
    $amount = new ProposedField(FieldName::Amount, '87.12', Confidence::High, new SourceSpan(1, 10, 16));
    $type = new ProposedField(FieldName::DocumentType, 'bill', Confidence::Medium);

    $result = new ExtractionResult([$amount, $type]);

    expect($result->get(FieldName::Amount))->toBe($amount)
        ->and($result->get(FieldName::DueDate))->toBeNull()
        ->and($result->fields())->toBe([$type, $amount]);
});

it('refuses two proposals for the same field', function (): void {
    new ExtractionResult([
        new ProposedField(FieldName::Amount, '1.00', Confidence::High),
        new ProposedField(FieldName::Amount, '2.00', Confidence::Low),
    ]);
})->throws(InvalidValue::class);

it('numbers letter pages from 1, in order', function (): void {
    expect((new LetterText([1 => 'one', 2 => 'two']))->pages)->toHaveCount(2);

    new LetterText([0 => 'zero']);
})->throws(InvalidValue::class);
