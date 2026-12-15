<?php

declare(strict_types=1);

use App\Models\Document;
use App\Vault\DecryptionFailed;
use Illuminate\Support\Facades\DB;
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

it('does not decrypt when the stored key was swapped from another document', function (): void {
    [$household, $member] = householdWith();
    $first = Document::factory()->for($household)->create();
    $second = Document::factory()->for($household)->create();

    DB::table('documents')->where('id', $first->id)->update(['wrapped_key' => $second->wrapped_key]);

    $this->withoutExceptionHandling()
        ->actingAs($member)
        ->get(route('households.documents.download', [$household, $first]));
})->throws(DecryptionFailed::class);

it('lists uploaded documents on the household page with download links', function (): void {
    [$household, $member] = householdWith();
    $document = Document::factory()->for($household)->create(['original_name' => 'School form.pdf']);

    $this->actingAs($member)
        ->get(route('households.show', $household))
        ->assertOk()
        ->assertSee('School form.pdf')
        ->assertSee(route('households.documents.download', [$household, $document]));
});
