<?php

declare(strict_types=1);

/*
 * Builds the synthetic sample letters from their JSON descriptions in this
 * folder, with no PDF or image library beyond PHP's GD:
 *
 * - "pdf": a one-page PDF with a text layer in Helvetica (WinAnsi encoding,
 *   which covers English and Spanish).
 * - "photo": a PNG drawn with the DejaVu Sans font, which covers Vietnamese,
 *   read with OCR like a phone photo.
 *
 *   php tests/Fixtures/letters/generate.php
 *
 * Everything in the letters is fictional.
 */

$font = '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf';

foreach (glob(__DIR__.'/*.json') ?: [] as $description) {
    /** @var array{file: string, kind: string, lines: list<string>} $letter */
    $letter = json_decode((string) file_get_contents($description), true, flags: JSON_THROW_ON_ERROR);
    $target = __DIR__.'/'.$letter['file'];

    if ($letter['kind'] === 'pdf') {
        file_put_contents($target, textPdf($letter['lines']));
    } else {
        imagepng(photo($letter['lines'], $font), $target);
    }

    echo "Wrote {$letter['file']}\n";
}

/**
 * @param  list<string>  $lines
 */
function textPdf(array $lines): string
{
    $escape = fn (string $line): string => strtr((string) mb_convert_encoding($line, 'Windows-1252', 'UTF-8'), ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    $content = "BT /F1 12 Tf 16 TL 72 740 Td\n";

    foreach ($lines as $line) {
        $content .= '('.$escape($line).") Tj T*\n";
    }

    $content .= 'ET';
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($content)." >>\nstream\n{$content}\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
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

/**
 * A letter page as a phone might capture it: off-white paper, dark text.
 *
 * @param  list<string>  $lines
 */
function photo(array $lines, string $font): GdImage
{
    $image = imagecreatetruecolor(1275, 1650);
    imagefill($image, 0, 0, (int) imagecolorallocate($image, 247, 245, 240));
    $ink = (int) imagecolorallocate($image, 34, 34, 34);

    foreach ($lines as $index => $line) {
        imagettftext($image, 26, 0, 90, 200 + $index * 64, $ink, $font, $line);
    }

    return $image;
}
