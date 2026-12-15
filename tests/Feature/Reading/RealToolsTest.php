<?php

declare(strict_types=1);

use App\Models\Document;
use App\Models\DocumentText;
use App\Models\Household;
use App\Models\User;
use App\Reading\ReadMethod;
use App\Uploads\StoreDocument;
use App\Vault\DocumentVault;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;

/*
 * These tests run the real pdfinfo, pdftotext, pdftoppm and tesseract, which
 * the Sail image and CI install. Tool versions differ slightly, so they check
 * for robust phrases rather than exact text. All images are drawn here with
 * synthetic text.
 */

const FONT = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

/**
 * Draws a synthetic letter (or, with no lines, a page of speckles) and
 * returns it as PNG or JPEG bytes.
 *
 * @param  list<string>  $lines
 */
function drawPage(array $lines, string $format = 'png'): string
{
    $image = imagecreatetruecolor(1275, 1650);
    imagefill($image, 0, 0, 0xFFFFFF);

    foreach ($lines as $index => $line) {
        imagettftext($image, 30, 0, 100, 250 + $index * 90, 0x000000, FONT, $line);
    }

    if ($lines === []) {
        mt_srand(3);
        for ($i = 0; $i < 2_000; $i++) {
            imagefilledellipse($image, mt_rand(0, 1274), mt_rand(0, 1649), mt_rand(2, 10), mt_rand(2, 10), 0x000000);
        }
    }

    ob_start();
    $format === 'png' ? imagepng($image) : imagejpeg($image, null, 90);

    return (string) ob_get_clean();
}

/**
 * A one-page PDF with no text layer: just a JPEG of the page, like a scan.
 */
function scannedPdf(string $jpeg): string
{
    $content = "q 612 0 0 792 0 0 cm /Im0 Do Q\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /XObject << /Im0 4 0 R >> >> /Contents 5 0 R >>',
        '<< /Type /XObject /Subtype /Image /Width 1275 /Height 1650 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg).">>\nstream\n{$jpeg}\nendstream",
        '<< /Length '.strlen($content).">>\nstream\n{$content}endstream",
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n{$object}\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $offset) {
        $pdf .= sprintf("%010d 00000 n \n", $offset);
    }

    return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
}

function storeAndRead(string $name, string $contents): Document
{
    $user = User::factory()->create();
    $household = Household::factory()->withHelper($user)->create();
    $file = UploadedFile::fake()->createWithContent($name, $contents);

    // Tests run queued jobs immediately, so this also reads the document.
    return app(StoreDocument::class)->handle($household, $user, $file)->refresh();
}

function textOf(Document $document): string
{
    $page = $document->texts()->firstOrFail();

    return app(DocumentVault::class)->decryptText($document->vaultEntry(), $document->id, DocumentText::purpose($page->page), $page->encrypted_text);
}

const LETTER_LINES = [
    'Sample Water Co. - FICTIONAL TEST LETTER',
    'Account TEST-1111-2222',
    'Amount due: $45.67',
    'Please pay by January 15, 2027 to avoid a late fee.',
];

it('reads the sample bill from its text layer', function (): void {
    $document = storeAndRead('bill.pdf', (string) file_get_contents(fixture('sample-letter.pdf')));

    expect($document->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->texts()->sole()->method)->toBe(ReadMethod::PdfText)
        ->and(textOf($document))->toContain('FICTIONAL TEST LETTER')->toContain('Amount due: $123.45');
});

it('reads a photo of a letter with OCR', function (): void {
    $document = storeAndRead('photo.png', drawPage(LETTER_LINES));

    expect($document->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->texts()->sole()->method)->toBe(ReadMethod::Ocr)
        ->and(textOf($document))->toContain('FICTIONAL TEST LETTER')->toContain('45.67');
});

it('reads a scanned PDF page, which has no text layer, with OCR', function (): void {
    $document = storeAndRead('scan.pdf', scannedPdf(drawPage(LETTER_LINES, 'jpeg')));

    expect($document->status)->toBe(DocumentStatus::NeedsReview)
        ->and($document->texts()->sole()->method)->toBe(ReadMethod::Ocr)
        ->and(textOf($document))->toContain('FICTIONAL TEST LETTER');
});

it('says it could not read a page of speckles', function (): void {
    $document = storeAndRead('speckles.png', drawPage([]));

    expect($document->status)->toBe(DocumentStatus::Failed)
        ->and($document->failure_reason)->toBe(ReadFailure::Unreadable)
        ->and($document->texts()->count())->toBe(0);
});

it('leaves no plaintext files behind, page images included', function (): void {
    storeAndRead('scan.pdf', scannedPdf(drawPage(LETTER_LINES, 'jpeg')));

    expect(File::isDirectory($this->workspaceDirectory) ? File::allFiles($this->workspaceDirectory, true) : [])->toBe([])
        ->and(File::isDirectory($this->workspaceDirectory) ? File::directories($this->workspaceDirectory) : [])->toBe([]);
});
