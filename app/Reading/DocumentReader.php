<?php

declare(strict_types=1);

namespace App\Reading;

use App\Models\Document;
use App\Uploads\FileType;
use App\Vault\DecryptionFailed;
use App\Vault\DocumentVault;
use Illuminate\Container\Attributes\Config;
use Letterbridge\Domain\Document\TextAmount;

/**
 * Reads the text of every page of a stored document.
 *
 * - Photos are read with OCR.
 * - PDFs use their own text layer. A page with too little text (usually a
 *   scanned page) is drawn as an image and read with OCR as well, and
 *   whichever reading found more words is kept.
 *
 * The document is decrypted into a private workspace that is deleted
 * afterwards, even when reading fails.
 */
final readonly class DocumentReader
{
    public function __construct(
        private DocumentVault $vault,
        private PdfTools $pdf,
        private Ocr $ocr,
        #[Config('letterbridge.reading.max_pages')] private int $maxPages,
        #[Config('letterbridge.reading.min_words')] private int $minWords,
        #[Config('letterbridge.reading.workspace_path')] private string $workspaceRoot,
    ) {}

    /**
     * @param  string  $languages  Tesseract languages, from Ocr::languagesFor()
     * @return list<PageText>
     *
     * @throws TooManyPages
     * @throws ToolFailed
     * @throws DecryptionFailed
     */
    public function read(Document $document, string $languages): array
    {
        return Workspace::use($this->workspaceRoot, function (Workspace $workspace) use ($document, $languages): array {
            $file = $workspace->write('document', $this->vault->decrypt($document->vaultEntry(), $document->id));

            if (FileType::from($document->mime)->isImage()) {
                return [new PageText(1, ReadMethod::Ocr, $this->ocr->read($file, $languages))];
            }

            return $this->readPdf($file, $workspace, $languages);
        });
    }

    /**
     * @return list<PageText>
     */
    private function readPdf(string $file, Workspace $workspace, string $languages): array
    {
        $pageCount = $this->pdf->pageCount($file);

        if ($pageCount > $this->maxPages) {
            throw TooManyPages::limit($this->maxPages);
        }

        $pages = [];

        foreach ($this->pdf->textPerPage($file, $pageCount) as $index => $text) {
            $page = new PageText($index + 1, ReadMethod::PdfText, $text);

            if (! TextAmount::isEnough($text, $this->minWords)) {
                $page = $this->betterOf($page, $this->ocrPage($file, $page->page, $workspace, $languages));
            }

            $pages[] = $page;
        }

        return $pages;
    }

    private function ocrPage(string $file, int $page, Workspace $workspace, string $languages): PageText
    {
        $image = $this->pdf->rasterize($file, $page, $workspace->path("page-{$page}"));

        try {
            return new PageText($page, ReadMethod::Ocr, $this->ocr->read($image, $languages));
        } finally {
            // Page images are plaintext too: remove each one as soon as it is read.
            if (is_file($image)) {
                unlink($image);
            }
        }
    }

    private function betterOf(PageText $fromPdf, PageText $fromOcr): PageText
    {
        return $fromOcr->words > $fromPdf->words ? $fromOcr : $fromPdf;
    }
}
