<?php

declare(strict_types=1);

namespace App\Reading;

/**
 * How a page's text was obtained.
 */
enum ReadMethod: string
{
    /** Taken from the text layer inside a PDF made on a computer. */
    case PdfText = 'pdf_text';

    /** Recognised from an image (a photo, a scan, or a scanned PDF page) with Tesseract. */
    case Ocr = 'ocr';
}
