<?php

declare(strict_types=1);

use App\Models\Document;
use App\Models\DocumentText;
use App\Reading\ReadMethod;
use App\Vault\DocumentVault;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;

function storePageText(Document $document, int $page, string $text): DocumentText
{
    return $document->texts()->create([
        'page' => $page,
        'method' => ReadMethod::PdfText,
        'encrypted_text' => app(DocumentVault::class)->encryptText($document->vaultEntry(), $document->id, DocumentText::purpose($page), $text),
        'word_count' => 3,
    ]);
}

it('stores page text encrypted, so the database never holds it in plain text', function (): void {
    $document = Document::factory()->create();

    $stored = storePageText($document, 1, 'Account TEST-0000-0000');

    $row = DB::table('document_texts')->where('id', $stored->id)->sole();
    expect($row->encrypted_text)->toStartWith('t1:')->not->toContain('TEST-0000')
        ->and(app(DocumentVault::class)->decryptText($document->vaultEntry(), $document->id, 'page:1', $stored->fresh()?->encrypted_text ?? ''))
        ->toBe('Account TEST-0000-0000');
});

it('lists pages in order and leaves the ciphertext out of arrays and JSON', function (): void {
    $document = Document::factory()->create();
    storePageText($document, 2, 'second');
    storePageText($document, 1, 'first');

    $texts = $document->texts;

    expect($texts->pluck('page')->all())->toBe([1, 2])
        ->and($texts->first()?->method)->toBe(ReadMethod::PdfText)
        ->and($texts->first()?->toArray())->not->toHaveKey('encrypted_text');
});

it('keeps one row per page', function (): void {
    $document = Document::factory()->create();
    storePageText($document, 1, 'first');

    storePageText($document, 1, 'again');
})->throws(UniqueConstraintViolationException::class);

it('deletes a document\'s text with the document', function (): void {
    $document = Document::factory()->create();
    storePageText($document, 1, 'first');

    $document->delete();

    expect(DocumentText::query()->count())->toBe(0);
});

it('records why reading failed as a code', function (): void {
    $document = Document::factory()->create();

    $document->forceFill(['status' => DocumentStatus::Failed, 'failure_reason' => ReadFailure::Unreadable])->save();

    expect(DB::table('documents')->where('id', $document->id)->value('failure_reason'))->toBe('unreadable')
        ->and($document->fresh()?->failure_reason)->toBe(ReadFailure::Unreadable)
        ->and(Document::factory()->create()->failure_reason)->toBeNull();
});
