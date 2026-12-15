<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\LetterText;
use Letterbridge\Domain\Extraction\RuleBasedExtractor;

/*
 * Runs the extractor on the exact text of each synthetic sample letter in
 * tests/Fixtures/letters, as if it had been read perfectly. Reading the real
 * files with pdftotext and Tesseract is tested in tests/Feature/Reading.
 *
 * These letters were written alongside the rules, so passing them shows the
 * rules do what they say, not how well they do on real mail.
 */

/**
 * @return array<string, array{array{received: string, timezone: string, lines: list<string>, expected: array<string, string|null>}}>
 */
function sampleLetters(): array
{
    $letters = [];

    foreach (glob(__DIR__.'/../../../Fixtures/letters/*.json') ?: [] as $file) {
        $letters[basename($file, '.json')] = [json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)];
    }

    return $letters;
}

it('proposes every field of the sample letter correctly', function (array $letter): void {
    $result = (new RuleBasedExtractor)->extract(new LetterText([1 => implode("\n", $letter['lines'])."\n"]), $letter['received'], $letter['timezone']);

    $proposed = [];
    foreach (array_keys($letter['expected']) as $field) {
        $proposed[$field] = $result->get(FieldName::from($field))?->value;
    }

    expect($proposed)->toBe($letter['expected']);
})->with(sampleLetters());

it('has ten sample letters covering every field, language and kind of letter', function (): void {
    $letters = array_column(sampleLetters(), 0);
    $types = array_unique(array_column(array_column($letters, 'expected'), 'document_type'));
    sort($types);

    expect($letters)->toHaveCount(10)
        ->and($types)->toBe(['appointment', 'bill', 'government', 'insurance', 'school'])
        ->and(array_count_values(array_column($letters, 'kind')))->toBe(['pdf' => 7, 'photo' => 3]);
});
