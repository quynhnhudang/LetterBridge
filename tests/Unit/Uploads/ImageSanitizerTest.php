<?php

declare(strict_types=1);

use App\Uploads\FileType;
use App\Uploads\ImageSanitizer;
use App\Uploads\UnreadableImage;

/**
 * @return array{0: int, 1: int, 2: int} red, green, blue
 */
function rgbAt(GdImage $image, int $x, int $y): array
{
    $colour = imagecolorat($image, $x, $y);

    return [($colour >> 16) & 0xFF, ($colour >> 8) & 0xFF, $colour & 0xFF];
}

/**
 * Writes a JPEG to a temporary file, red on the left half and blue on the
 * right, with an EXIF Orientation tag. Generated during the test so no large
 * file is committed. The tag is a minimal EXIF block (one TIFF entry)
 * inserted straight after the JPEG's start-of-image marker.
 */
function sidewaysJpeg(int $width, int $height, int $orientation): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, intdiv($width, 2) - 1, $height - 1, (int) imagecolorallocate($image, 220, 30, 30));
    imagefilledrectangle($image, intdiv($width, 2), 0, $width - 1, $height - 1, (int) imagecolorallocate($image, 30, 30, 220));

    ob_start();
    imagejpeg($image, null, 90);
    $jpeg = (string) ob_get_clean();

    // Little-endian TIFF header, then one IFD entry: tag 0x0112 (Orientation), type SHORT, count 1.
    $tiff = "II\x2A\x00".pack('V', 8).pack('v', 1).pack('vvVv', 0x0112, 3, 1, $orientation)."\x00\x00".pack('V', 0);
    $exif = "Exif\x00\x00".$tiff;

    $path = (string) tempnam(sys_get_temp_dir(), 'lb-test-jpeg-');
    file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($jpeg, 2));

    return $path;
}

beforeEach(function (): void {
    $this->sanitizer = new ImageSanitizer(maxPixels: 50_000_000, maxLongEdge: 3_300);
    $this->outputs = [];
});

afterEach(function (): void {
    array_map('unlink', array_filter($this->outputs, 'is_file'));
});

it('removes GPS, camera details and other metadata from a JPEG', function (): void {
    expect(exif_read_data(fixture('rotated-with-gps.jpg')))->toHaveKey('GPSLatitude');

    $this->outputs[] = $clean = $this->sanitizer->sanitize(fixture('rotated-with-gps.jpg'), FileType::Jpeg);

    $exif = @exif_read_data($clean) ?: [];

    expect($exif)->not->toHaveKey('GPSLatitude')
        ->and($exif)->not->toHaveKey('Make')
        ->and($exif)->not->toHaveKey('Orientation')
        ->and((string) file_get_contents($clean))->not->toContain('SYNTHETIC-FIXTURE-MARKER');
});

it('turns a sideways phone photo upright before removing the orientation tag', function (): void {
    $this->outputs[] = $clean = $this->sanitizer->sanitize(fixture('rotated-with-gps.jpg'), FileType::Jpeg);

    $image = imagecreatefromjpeg($clean);
    [$redTop] = rgbAt($image, 10, 5);
    [, , $blueBottom] = rgbAt($image, 10, 34);

    // Stored as 40 × 20 with red on the left; upright it is 20 × 40 with red on top.
    expect(imagesx($image))->toBe(20)
        ->and(imagesy($image))->toBe(40)
        ->and($redTop)->toBeGreaterThan(150)
        ->and($blueBottom)->toBeGreaterThan(150);
});

it('removes text and XMP metadata from a PNG and keeps its size', function (): void {
    $this->outputs[] = $clean = $this->sanitizer->sanitize(fixture('with-metadata.png'), FileType::Png);

    [$width, $height] = (array) getimagesize($clean);

    expect((string) file_get_contents($clean))->not->toContain('SYNTHETIC-FIXTURE-MARKER')
        ->and($width)->toBe(30)
        ->and($height)->toBe(10);
});

it('leaves the original file untouched', function (): void {
    $before = hash_file('sha256', fixture('rotated-with-gps.jpg'));

    $this->outputs[] = $this->sanitizer->sanitize(fixture('rotated-with-gps.jpg'), FileType::Jpeg);

    expect(hash_file('sha256', fixture('rotated-with-gps.jpg')))->toBe($before);
});

it('rejects a file that only claims to be an image', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'not-an-image-');
    file_put_contents($path, "\xFF\xD8\xFF".random_bytes(200));
    $this->outputs[] = $path;

    $this->sanitizer->sanitize($path, FileType::Jpeg);
})->throws(UnreadableImage::class);

it('rejects images with more pixels than allowed before decoding them', function (): void {
    (new ImageSanitizer(maxPixels: 799, maxLongEdge: 3_300))->sanitize(fixture('rotated-with-gps.jpg'), FileType::Jpeg);
})->throws(UnreadableImage::class, 'too many pixels');

it('scales a large sideways phone photo down to 3,300 pixels on its long edge and turns it upright', function (): void {
    // 24 megapixels stored sideways, as many phones save portrait photos.
    $this->outputs[] = $original = sidewaysJpeg(6000, 4000, orientation: 6);
    expect(exif_read_data($original))->toHaveKey('Orientation');

    $this->outputs[] = $clean = $this->sanitizer->sanitize($original, FileType::Jpeg);

    $image = imagecreatefromjpeg($clean);
    [$redTop] = rgbAt($image, 1100, 100);
    [, , $blueBottom] = rgbAt($image, 1100, 3200);

    // Scaled from 6000 × 4000 to 3300 × 2200, then turned upright to 2200 × 3300 with red on top.
    expect(imagesx($image))->toBe(2200)
        ->and(imagesy($image))->toBe(3300)
        ->and($redTop)->toBeGreaterThan(150)
        ->and($blueBottom)->toBeGreaterThan(150);
});

it('scales large PNGs down too, keeping their proportions', function (): void {
    $png = imagecreatetruecolor(4000, 1000);
    $this->outputs[] = $original = (string) tempnam(sys_get_temp_dir(), 'lb-test-png-');
    imagepng($png, $original);

    $this->outputs[] = $clean = $this->sanitizer->sanitize($original, FileType::Png);

    [$width, $height] = (array) getimagesize($clean);

    expect($width)->toBe(3300)
        ->and($height)->toBe(825);
});
