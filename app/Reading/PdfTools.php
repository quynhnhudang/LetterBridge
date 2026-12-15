<?php

declare(strict_types=1);

namespace App\Reading;

use Illuminate\Container\Attributes\Config;

/**
 * Poppler's command-line tools: page count, the PDF's own text, and page images for OCR.
 */
final readonly class PdfTools
{
    public function __construct(
        private ToolRunner $tools,
        #[Config('letterbridge.uploads.max_long_edge_pixels')] private int $maxLongEdge,
    ) {}

    /**
     * @throws ToolFailed
     */
    public function pageCount(string $pdf): int
    {
        $info = $this->tools->run(['pdfinfo', $pdf], 15);

        if (preg_match('/^Pages:\s+(\d+)$/m', $info, $match) !== 1) {
            throw ToolFailed::unexpectedOutput('pdfinfo');
        }

        return (int) $match[1];
    }

    /**
     * The text layer of every page, in order. A page with no text layer, such
     * as a scanned page, comes back as an empty or nearly empty string.
     *
     * @return list<string> exactly $pages entries
     *
     * @throws ToolFailed
     */
    public function textPerPage(string $pdf, int $pages): array
    {
        // "-" writes to standard output; pdftotext ends every page with a form feed.
        $output = $this->tools->run(['pdftotext', '-enc', 'UTF-8', '-layout', '-l', (string) $pages, $pdf, '-'], 60);
        $texts = array_slice(explode("\f", $output), 0, $pages);

        return array_pad($texts, $pages, '');
    }

    /**
     * Draws one page as a grayscale PNG for OCR and returns its path. The
     * image is scaled to fit the same box as stored photos (ADR 0004), about
     * 300 DPI for a letter page, so an oversized page cannot make a huge image.
     *
     * @throws ToolFailed
     */
    public function rasterize(string $pdf, int $page, string $outputPrefix): string
    {
        $this->tools->run([
            'pdftoppm', '-gray', '-png', '-singlefile',
            '-scale-to', (string) $this->maxLongEdge,
            '-f', (string) $page, '-l', (string) $page,
            $pdf, $outputPrefix,
        ], 60);

        return $outputPrefix.'.png';
    }
}
