<?php

declare(strict_types=1);

namespace App\Uploads;

use finfo;

/**
 * The file types Letterbridge accepts, identified by their content.
 *
 * finfo reads the file's first bytes ("magic numbers"), so renaming
 * malware.exe to letter.pdf does not make it a PDF. The file extension and
 * the browser's Content-Type header are never trusted.
 */
enum FileType: string
{
    case Pdf = 'application/pdf';
    case Jpeg = 'image/jpeg';
    case Png = 'image/png';

    public static function detect(string $path): ?self
    {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);

        return is_string($mime) ? self::tryFrom($mime) : null;
    }

    public function isImage(): bool
    {
        return $this !== self::Pdf;
    }
}
