<?php

declare(strict_types=1);

use App\Models\ExtractedField;
use App\Models\Household;
use App\Models\User;
use App\Uploads\StoreDocument;
use App\Vault\DocumentVault;
use Illuminate\Http\UploadedFile;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/*
 * Uploads each synthetic sample letter (tests/Fixtures/letters) and lets the
 * real pipeline run: pdftotext or Tesseract, then the extractor. The
 * household speaks the letter's language, so OCR is asked for it.
 *
 * Text PDFs must come out exactly right. Photos go through OCR, which can
 * misread a character (it read "học" as "hoc" when this was written), so
 * for them the test sets a floor instead of demanding every field.
 */

/**
 * @return array{actual: array<string, string|null>, expected: array<string, string|null>, kind: string}
 */
function runSampleLetter(string $name): array
{
    $letter = json_decode((string) file_get_contents(fixture("letters/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    $language = Language::from(substr($name, 0, 2));

    $user = User::factory()->create();
    $household = Household::factory()->withMember($user, HouseholdRole::Helper)->create(['timezone' => $letter['timezone']]);
    $household->memberFor($user)?->update(['language' => $language]);

    $document = app(StoreDocument::class)->handle($household, $user, UploadedFile::fake()->createWithContent($letter['file'], (string) file_get_contents(fixture("letters/{$letter['file']}"))));
    $document->forceFill(['created_at' => $letter['received'].' 18:00:00'])->save();

    expect($document->refresh()->status)->toBe(DocumentStatus::NeedsReview);

    $vault = app(DocumentVault::class);
    $actual = array_fill_keys(array_keys($letter['expected']), null);
    foreach ($document->extraction?->fields ?? [] as $field) {
        $actual[$field->field->value] = $vault->decryptText($document->vaultEntry(), $document->id, ExtractedField::valuePurpose($field->field), $field->encrypted_value);
    }

    return ['actual' => $actual, 'expected' => $letter['expected'], 'kind' => $letter['kind']];
}

/**
 * @return list<string>
 */
function sampleLetterNames(string $kind): array
{
    $names = [];
    foreach (glob(fixture('letters').'/*.json') ?: [] as $file) {
        if (json_decode((string) file_get_contents($file), true)['kind'] === $kind) {
            $names[] = basename($file, '.json');
        }
    }

    return $names;
}

it('reads and proposes every field of each text PDF exactly', function (string $name): void {
    $run = runSampleLetter($name);

    expect($run['actual'])->toBe($run['expected']);
})->with(sampleLetterNames('pdf'));

it('gets at least 17 of the 18 fields of the photo letters right through OCR', function (): void {
    $right = 0;
    $total = 0;

    foreach (sampleLetterNames('photo') as $name) {
        $run = runSampleLetter($name);
        foreach ($run['expected'] as $field => $value) {
            $total++;
            $right += $run['actual'][$field] === $value ? 1 : 0;
        }
    }

    expect($total)->toBe(18)->and($right)->toBeGreaterThanOrEqual(17);
});
