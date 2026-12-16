<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Vault\DecryptionFailed;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Letterbridge\Domain\Household\HouseholdRole;

it('decrypts and streams the file to a household member', function (): void {
    [$household, $member] = householdWith(HouseholdRole::Member);
    $document = Document::factory()->for($household)->create(['original_name' => 'Electric bill.pdf']);

    $response = $this->actingAs($member)
        ->get(route('households.documents.download', [$household, $document]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertDownload('Electric bill.pdf');

    expect($response->streamedContent())->toStartWith('%PDF-1.4')
        ->toContain('Synthetic Letterbridge test document '.$document->id)
        ->and((string) $response->headers->get('Cache-Control'))->toContain('no-store');
});

it('explains in plain words when the file cannot be decrypted, and logs only the ID and class', function (Closure $damage): void {
    Log::spy();
    [$household, $member] = householdWith();
    $document = Document::factory()->for($household)->create(['original_name' => 'Tax notice.pdf']);
    $damage($document);

    $this->actingAs($member)
        ->get(route('households.documents.download', [$household, $document]))
        ->assertInternalServerError()
        ->assertSeeText('This letter could not be opened')
        ->assertSee(route('households.documents.show', [$household, $document]))
        ->assertDontSee('Tax notice.pdf');

    Log::shouldHaveReceived('warning')->once()->with('Decrypting a document for download failed.', [
        'document_id' => $document->id,
        'exception' => DecryptionFailed::class,
    ]);
    expect(ActivityLog::query()->where('action', ActivityAction::DocumentDownloaded)->exists())->toBeFalse();
})->with([
    'the stored key was swapped from another document' => [function (Document $document): void {
        $other = Document::factory()->for($document->household)->create();
        DB::table('documents')->where('id', $document->id)->update(['wrapped_key' => $other->wrapped_key]);
        $document->refresh();
    }],
    'the stored file was damaged' => [function (Document $document): void {
        file_put_contents(config()->string('letterbridge.vault.path').'/'.$document->vault_path, 'damaged');
    }],
]);

it('lists uploaded documents on the household page with download links', function (): void {
    [$household, $member] = householdWith();
    $document = Document::factory()->for($household)->create(['original_name' => 'School form.pdf']);

    $this->actingAs($member)
        ->get(route('households.show', $household))
        ->assertOk()
        ->assertSee('School form.pdf')
        ->assertSee(route('households.documents.download', [$household, $document]));
});
