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

beforeEach(function (): void {
    $this->sanitizer = new ImageSanitizer(maxPixels: 50_000_000);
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
    (new ImageSanitizer(maxPixels: 799))->sanitize(fixture('rotated-with-gps.jpg'), FileType::Jpeg);
})->throws(UnreadableImage::class, 'too many pixels');
