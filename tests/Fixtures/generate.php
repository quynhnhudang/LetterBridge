<?php

declare(strict_types=1);

/*
 * Rebuilds the synthetic test fixtures in this folder. See README.md for the
 * exiftool commands that add metadata afterwards.
 *
 *   php tests/Fixtures/generate.php
 */

$dir = __DIR__;

// 40 × 20 photo: left half red, right half blue. With an EXIF orientation of 6
// ("rotate 90° clockwise to display"), the upright image is 20 × 40 with red on top.
$photo = imagecreatetruecolor(40, 20);
imagefilledrectangle($photo, 0, 0, 19, 19, (int) imagecolorallocate($photo, 220, 0, 0));
imagefilledrectangle($photo, 20, 0, 39, 19, (int) imagecolorallocate($photo, 0, 0, 220));
imagejpeg($photo, $dir.'/rotated-with-gps.jpg', 95);

$png = imagecreatetruecolor(30, 10);
imagefilledrectangle($png, 0, 0, 29, 9, (int) imagecolorallocate($png, 0, 128, 0));
imagepng($png, $dir.'/with-metadata.png');

// A one-page PDF with a text layer, written by hand so no PDF library is needed.
// Everything in it is fictional.
$text = 'BT /F1 14 Tf 72 720 Td (Sample Utility Co. - FICTIONAL TEST LETTER) Tj 0 -24 Td (Account TEST-0000-0000. Amount due: $123.45. Due December 22.) Tj ET';
$objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
    '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
    '<< /Length '.strlen($text)." >>\nstream\n{$text}\nendstream",
    '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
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

$pdf .= "trailer\n<< /Size ".(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

file_put_contents($dir.'/sample-letter.pdf', $pdf);

echo "Fixtures written. Now run the exiftool commands in tests/Fixtures/README.md.\n";
