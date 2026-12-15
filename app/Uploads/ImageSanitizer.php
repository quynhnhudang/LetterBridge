<?php

declare(strict_types=1);

namespace App\Uploads;

use GdImage;
use Illuminate\Container\Attributes\Config;

/**
 * Removes all metadata from photos by decoding the pixels and encoding them
 * again. Phone photos often carry GPS coordinates, the device model and the
 * time they were taken; none of that survives re-encoding.
 *
 * Phones also store photos sideways and add an EXIF "Orientation" tag telling
 * viewers to rotate them. Stripping the tag without rotating the pixels would
 * leave letters sideways for OCR, so we rotate first.
 *
 * Large photos are scaled down before rotating (ADR 0004). Every GD image
 * holds about 4 bytes per pixel, and rotating makes a second copy, so
 * rotating the small image instead of the full-size one keeps memory low.
 */
final readonly class ImageSanitizer
{
    private const int JPEG_QUALITY = 90;

    private const int PNG_COMPRESSION = 6;

    public function __construct(
        #[Config('letterbridge.uploads.max_image_pixels')] private int $maxPixels,
        #[Config('letterbridge.uploads.max_long_edge_pixels')] private int $maxLongEdge,
    ) {}

    /**
     * Writes a cleaned copy to a new temporary file and returns its path.
     * The caller must delete that file.
     *
     * Order matters for memory: check the size in the header, decode, scale
     * down, then rotate.
     *
     * @throws UnreadableImage
     */
    public function sanitize(string $path, FileType $type): string
    {
        // Check the size from the header before decoding, so a small file that
        // claims to be 100,000 × 100,000 pixels cannot exhaust memory.
        $size = $this->quietly(fn (): array|false => getimagesize($path));

        if ($size === false) {
            throw UnreadableImage::corrupt();
        }

        if ($this->maxPixels < $size[0] * $size[1]) {
            throw UnreadableImage::tooLarge();
        }

        $image = $this->quietly(fn (): GdImage|false => match ($type) {
            FileType::Jpeg => imagecreatefromjpeg($path),
            FileType::Png => imagecreatefrompng($path),
            FileType::Pdf => false,
        });

        if ($image === false) {
            throw UnreadableImage::corrupt();
        }

        // Replacing $image frees the full-size copy as soon as the smaller one exists.
        $image = $this->scaleDown($image);

        if ($type === FileType::Jpeg) {
            $image = $this->applyOrientation($image, $this->orientation($path));
        }

        $output = (string) tempnam(sys_get_temp_dir(), 'lb-img-');

        $written = $type === FileType::Png
            ? $this->writePng($image, $output)
            : imagejpeg($image, $output, self::JPEG_QUALITY);

        if (! $written) {
            unlink($output);

            throw UnreadableImage::corrupt();
        }

        return $output;
    }

    /**
     * Shrinks the image so its longer side is at most $maxLongEdge pixels,
     * keeping the proportions. Smaller images are returned unchanged.
     */
    private function scaleDown(GdImage $image): GdImage
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $longEdge = max($width, $height);

        if ($longEdge <= $this->maxLongEdge) {
            return $image;
        }

        $ratio = $this->maxLongEdge / $longEdge;
        $scaled = imagescale(
            $image,
            max(1, (int) round($width * $ratio)),
            max(1, (int) round($height * $ratio)),
        );

        if ($scaled === false) {
            throw UnreadableImage::corrupt();
        }

        return $scaled;
    }

    private function writePng(GdImage $image, string $output): bool
    {
        imagealphablending($image, false);
        imagesavealpha($image, true);

        return imagepng($image, $output, self::PNG_COMPRESSION);
    }

    /**
     * EXIF orientation values 1 to 8; anything missing or unreadable counts as 1 (upright).
     */
    private function orientation(string $path): int
    {
        $exif = $this->quietly(fn (): array|false => exif_read_data($path));
        $value = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;

        return is_int($value) && $value >= 1 && $value <= 8 ? $value : 1;
    }

    /**
     * GD's imagerotate() turns counter-clockwise, so -90 means 90° clockwise.
     */
    private function applyOrientation(GdImage $image, int $orientation): GdImage
    {
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            5, 6 => imagerotate($image, -90, 0),
            7, 8 => imagerotate($image, 90, 0),
            default => $image,
        };

        if ($rotated === false) {
            throw UnreadableImage::corrupt();
        }

        // 2, 4, 5 and 7 are mirrored versions of 1, 3, 6 and 8.
        match ($orientation) {
            2, 5, 7 => imageflip($rotated, IMG_FLIP_HORIZONTAL),
            4 => imageflip($rotated, IMG_FLIP_VERTICAL),
            default => true,
        };

        return $rotated;
    }

    /**
     * GD and EXIF functions report bad input as PHP warnings *and* a false
     * return value. We check the return value, so the warning is not needed.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function quietly(callable $callback): mixed
    {
        set_error_handler(static fn (): bool => true);

        try {
            return $callback();
        } finally {
            restore_error_handler();
        }
    }
}
