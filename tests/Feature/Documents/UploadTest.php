<?php

declare(strict_types=1);

use App\Jobs\ReadDocument;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Household;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Household\HouseholdRole;

function fixtureUpload(string $name, ?string $clientName = null): UploadedFile
{
    return UploadedFile::fake()->createWithContent($clientName ?? $name, (string) file_get_contents(fixture($name)));
}

function uploadTo(Household $household, UploadedFile $file): TestResponse
{
    return test()->post(route('households.documents.store', $household), ['document' => $file]);
}

// Reading itself is tested in tests/Feature/Reading; here it is only queued.
beforeEach(fn () => Queue::fake());

it('encrypts and stores a PDF uploaded by any member', function (): void {
    [$household, $member] = householdWith(HouseholdRole::Member);
    $original = (string) file_get_contents(fixture('sample-letter.pdf'));

    $this->actingAs($member);
    $response = uploadTo($household, fixtureUpload('sample-letter.pdf', 'Water bill — December.pdf'))
        ->assertSessionHasNoErrors();

    $document = Document::sole();
    $response->assertRedirect(route('households.documents.show', [$household, $document]));
    $stored = (string) file_get_contents($this->vaultDirectory.'/'.$document->vault_path);

    expect($document->household_id)->toBe($household->id)
        ->and($document->uploaded_by)->toBe($member->id)
        ->and($document->original_name)->toBe('Water bill — December.pdf')
        ->and($document->mime)->toBe('application/pdf')
        ->and($document->status)->toBe(DocumentStatus::Uploaded)
        ->and($document->size_bytes)->toBe(strlen($original))
        ->and($document->sha256)->toBe(hash('sha256', $original))
        ->and($stored)->not->toContain('FICTIONAL TEST LETTER')
        ->and($stored)->not->toContain('%PDF');
});

it('queues the new document for reading', function (): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, fixtureUpload('sample-letter.pdf'));

    Queue::assertPushed(ReadDocument::class, fn (ReadDocument $job): bool => $job->document->is(Document::sole()));
});

it('stores the original file name encrypted in the database', function (): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, fixtureUpload('sample-letter.pdf', 'IRS notice.pdf'));

    $raw = DB::table('documents')->value('original_name');

    expect($raw)->not->toContain('IRS')
        ->and(Document::sole()->original_name)->toBe('IRS notice.pdf');
});

it('strips metadata from photos before encrypting them', function (string $fixture, string $mime): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, fixtureUpload($fixture))->assertSessionHasNoErrors();

    $document = Document::sole();
    $downloaded = $this->get(route('households.documents.download', [$household, $document]))->streamedContent();

    expect($document->mime)->toBe($mime)
        ->and($downloaded)->not->toContain('SYNTHETIC-FIXTURE-MARKER')
        ->and($downloaded)->not->toContain('Letterbridge Test Camera');
})->with([
    'JPEG' => ['rotated-with-gps.jpg', 'image/jpeg'],
    'PNG' => ['with-metadata.png', 'image/png'],
]);

it('rejects files that are not really a PDF, JPEG or PNG', function (UploadedFile $file): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, $file)->assertSessionHasErrors('document');

    expect(Document::count())->toBe(0)
        ->and(glob($this->vaultDirectory.'/*') ?: [])->toBeEmpty();
})->with([
    'plain text' => fn () => UploadedFile::fake()->createWithContent('notes.txt', 'Just some text'),
    'a Windows program renamed to .pdf' => fn () => UploadedFile::fake()->createWithContent('letter.pdf', "MZ\x90\x00\x03\x00\x00\x00".str_repeat("\x00", 120).'This program cannot be run in DOS mode.'),
    'a GIF renamed to .png' => fn () => UploadedFile::fake()->createWithContent('photo.png', "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;"),
    'an HTML page renamed to .jpg' => fn () => UploadedFile::fake()->createWithContent('photo.jpg', '<!DOCTYPE html><html><script>alert(1)</script></html>'),
]);

it('rejects files larger than 10 MB', function (): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, UploadedFile::fake()->create('big.pdf', 10_241, 'application/pdf'))
        ->assertSessionHasErrors(['document' => __('The file is larger than 10 MB.')]);

    expect(Document::count())->toBe(0);
});

it('rejects an upload that is the same file as one already in the household', function (): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, fixtureUpload('sample-letter.pdf'))->assertSessionHasNoErrors();
    uploadTo($household, fixtureUpload('sample-letter.pdf', 'renamed copy.pdf'))
        ->assertSessionHasErrors(['document' => __('This exact file has already been uploaded to your household.')]);

    expect(Document::count())->toBe(1)
        ->and(glob($this->vaultDirectory.'/*') ?: [])->toHaveCount(1);
    Queue::assertPushed(ReadDocument::class, 1);
});

it('removes the encrypted file when saving the document row fails', function (): void {
    [$household, $user] = householdWith();

    // Fail inside the transaction, after the vault has already written the file.
    ActivityLog::creating(fn (): never => throw new RuntimeException('Simulated database failure.'));

    $this->actingAs($user)->withoutExceptionHandling();

    expect(fn () => uploadTo($household, fixtureUpload('sample-letter.pdf')))
        ->toThrow(RuntimeException::class, 'Simulated database failure.');

    expect(Document::count())->toBe(0)
        ->and(glob($this->vaultDirectory.'/*') ?: [])->toBeEmpty();
    Queue::assertNothingPushed();
});

it('treats a duplicate that slips past the first check as a duplicate and removes its file', function (): void {
    [$household, $user] = householdWith();
    $competitor = null;

    // Simulates two uploads of the same file at the same moment: just before
    // this upload's row is inserted, another row with the same hash appears.
    Document::creating(function (Document $document) use (&$competitor): void {
        if ($competitor !== null) {
            return;
        }

        $competitor = Document::factory()->for($document->household)->make();
        $competitor->sha256 = $document->sha256;
        $competitor->save();
    });

    $this->actingAs($user);
    uploadTo($household, fixtureUpload('sample-letter.pdf'))
        ->assertSessionHasErrors(['document' => __('This exact file has already been uploaded to your household.')]);

    // Only the competing upload's file is left: this upload's file was removed.
    expect(glob($this->vaultDirectory.'/*') ?: [])->toBe([$this->vaultDirectory.'/'.$competitor->vault_path]);
});

it('allows the same file in two different households', function (): void {
    [$first, $firstUser] = householdWith();
    [$second, $secondUser] = householdWith();

    $this->actingAs($firstUser);
    uploadTo($first, fixtureUpload('sample-letter.pdf'))->assertSessionHasNoErrors();
    $this->actingAs($secondUser);
    uploadTo($second, fixtureUpload('sample-letter.pdf'))->assertSessionHasNoErrors();

    expect(Document::count())->toBe(2);
});

it('rejects a photo that cannot be decoded', function (): void {
    [$household, $user] = householdWith();

    $this->actingAs($user);
    uploadTo($household, UploadedFile::fake()->createWithContent('broken.jpg', "\xFF\xD8\xFF\xE0".random_bytes(300)))
        ->assertSessionHasErrors('document');

    expect(Document::count())->toBe(0);
});

it('limits how many files one person can upload in an hour', function (): void {
    [$household, $user] = householdWith();
    $this->actingAs($user);

    foreach (range(1, 30) as $i) {
        uploadTo($household, UploadedFile::fake()->createWithContent("letter-{$i}.pdf", "%PDF-1.4\n% synthetic {$i}\n%%EOF\n"))
            ->assertSessionHasNoErrors();
    }

    uploadTo($household, UploadedFile::fake()->createWithContent('one-more.pdf', "%PDF-1.4\n% synthetic 31\n%%EOF\n"))
        ->assertTooManyRequests();
});
