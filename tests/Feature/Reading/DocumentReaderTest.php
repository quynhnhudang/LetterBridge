<?php

declare(strict_types=1);

use App\Models\Document;
use App\Reading\DocumentReader;
use App\Reading\Ocr;
use App\Reading\PageText;
use App\Reading\ReadMethod;
use App\Reading\ToolFailed;
use App\Reading\ToolRunner;
use App\Reading\TooManyPages;
use Illuminate\Process\FakeProcessResult;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Letterbridge\Domain\Language;

const LETTER_PAGE = 'Sample Utility Co. FICTIONAL TEST LETTER. Account TEST-0000-0000. Amount due: $123.45. Due December 22.';

/**
 * Fakes the four reading tools. Each value is the output for that tool, a
 * fake result, or a closure that gets the PendingProcess. Any other command
 * fails the test.
 *
 * @param  array<string, string|FakeProcessResult|Closure>  $outputs
 */
function fakeTools(array $outputs): void
{
    $fakes = [];

    foreach ($outputs as $tool => $output) {
        $fakes["'{$tool}' *"] = is_string($output) ? Process::result($output) : $output;
    }

    Process::fake($fakes)->preventStrayProcesses();
}

function ran(string $tool): Closure
{
    return fn (PendingProcess $process): bool => is_array($process->command) && $process->command[0] === $tool;
}

/**
 * @return list<PageText>
 */
function readDocument(Document $document, string $languages = 'eng'): array
{
    return app(DocumentReader::class)->read($document, $languages);
}

describe('PDFs', function (): void {
    it('uses the text layer of every page when it has enough words', function (): void {
        fakeTools(['pdfinfo' => "Title: x\nPages:           2\n", 'pdftotext' => LETTER_PAGE."\f".LETTER_PAGE." Page 2.\f"]);

        $pages = readDocument(Document::factory()->create());

        expect($pages)->toHaveCount(2)
            ->and($pages[0]->page)->toBe(1)
            ->and($pages[0]->method)->toBe(ReadMethod::PdfText)
            ->and($pages[0]->text)->toBe(LETTER_PAGE)
            ->and($pages[1]->page)->toBe(2);
        Process::assertNotRan(ran('pdftoppm'));
        Process::assertNotRan(ran('tesseract'));
    });

    it('reads a page with too little text with OCR, and keeps the reading with more words', function (): void {
        fakeTools([
            'pdfinfo' => "Pages: 2\n",
            'pdftotext' => LETTER_PAGE."\f\f",
            'pdftoppm' => '',
            'tesseract' => 'Second page, scanned: please pay the amount due by December 22.',
        ]);

        $pages = readDocument(Document::factory()->create(), 'eng+vie');

        expect($pages[0]->method)->toBe(ReadMethod::PdfText)
            ->and($pages[1]->method)->toBe(ReadMethod::Ocr)
            ->and($pages[1]->text)->toContain('Second page');
        Process::assertRanTimes(ran('pdftoppm'), 1);
        Process::assertRan(fn (PendingProcess $process): bool => ran('pdftoppm')($process)
            && array_slice($process->command, 4, 6) === ['-scale-to', '3300', '-f', '2', '-l', '2']);
        Process::assertRan(fn (PendingProcess $process): bool => ran('tesseract')($process)
            && array_slice($process->command, 2) === ['stdout', '-l', 'eng+vie']);
    });

    it('keeps the text layer when OCR finds fewer words', function (): void {
        fakeTools(['pdfinfo' => "Pages: 1\n", 'pdftotext' => "Short note here\f", 'pdftoppm' => '', 'tesseract' => 'x']);

        $pages = readDocument(Document::factory()->create());

        expect($pages[0]->method)->toBe(ReadMethod::PdfText)
            ->and($pages[0]->text)->toBe('Short note here');
    });

    it('refuses a PDF over the page limit before reading any text', function (): void {
        fakeTools(['pdfinfo' => "Pages: 11\n"]);

        expect(fn () => readDocument(Document::factory()->create()))->toThrow(TooManyPages::class);
        Process::assertNotRan(ran('pdftotext'));
    });

    it('fails clearly when pdfinfo gives no page count', function (): void {
        fakeTools(['pdfinfo' => "Title: nothing useful\n"]);

        readDocument(Document::factory()->create());
    })->throws(ToolFailed::class, 'pdfinfo gave output in a form');
});

it('reads a photo with OCR in the household\'s languages', function (): void {
    fakeTools(['tesseract' => LETTER_PAGE]);

    $pages = readDocument(Document::factory()->create(['mime' => 'image/jpeg']), 'eng+spa');

    expect($pages)->toHaveCount(1)
        ->and($pages[0]->method)->toBe(ReadMethod::Ocr)
        ->and($pages[0]->words)->toBe(12);
    Process::assertRan(fn (PendingProcess $process): bool => ran('tesseract')($process) && in_array('eng+spa', $process->command, true));
});

describe('the workspace', function (): void {
    it('decrypts the document into a private folder that only exists while reading', function (): void {
        $seen = [];
        fakeTools(['tesseract' => function (PendingProcess $process) use (&$seen) {
            $file = $process->command[1];
            $seen = [
                'contents' => file_get_contents($file),
                'file mode' => fileperms($file) & 0777,
                'folder mode' => fileperms(dirname($file)) & 0777,
            ];

            return Process::result(LETTER_PAGE);
        }]);
        $document = Document::factory()->create(['mime' => 'image/png']);

        readDocument($document);

        expect($seen['contents'])->toContain('Synthetic Letterbridge test document '.$document->id)
            ->and($seen['file mode'])->toBe(0600)
            ->and($seen['folder mode'])->toBe(0700)
            ->and(File::directories($this->workspaceDirectory))->toBe([]);
    });

    it('is deleted when a tool fails, and the error does not repeat the tool\'s output', function (): void {
        fakeTools(['pdfinfo' => Process::result('Pages: 1', 'Syntax Error: Account TEST-0000-0000', 1)]);

        expect(fn () => readDocument(Document::factory()->create()))
            ->toThrow(function (ToolFailed $e): void {
                expect($e->getMessage())->toBe('pdfinfo failed with exit code 1.');
            });
        expect(File::directories($this->workspaceDirectory))->toBe([]);
    });

    it('is deleted when OCR fails part-way through a PDF, page images included', function (): void {
        fakeTools([
            'pdfinfo' => "Pages: 1\n",
            'pdftotext' => "\f",
            'pdftoppm' => function (PendingProcess $process) {
                file_put_contents(end($process->command).'.png', 'page image');

                return Process::result();
            },
            'tesseract' => Process::result('', 'error', 1),
        ]);

        expect(fn () => readDocument(Document::factory()->create()))->toThrow(ToolFailed::class, 'tesseract');
        expect(File::directories($this->workspaceDirectory))->toBe([]);
    });

    it('prunes workspaces left behind by a stopped worker after an hour', function (): void {
        $old = $this->workspaceDirectory.'/old';
        $recent = $this->workspaceDirectory.'/recent';
        File::ensureDirectoryExists($old);
        File::ensureDirectoryExists($recent);
        file_put_contents($old.'/document', 'plaintext');
        touch($old, time() - 61 * 60);

        $this->artisan('reading:prune-workspaces')->assertSuccessful();

        expect(is_dir($old))->toBeFalse()
            ->and(is_dir($recent))->toBeTrue();
    });
});

it('stops a tool that runs too long', function (): void {
    expect(fn () => app(ToolRunner::class)->run(['sleep', '5'], 1))
        ->toThrow(ToolFailed::class, 'sleep took longer than 1 seconds and was stopped.');
});

it('asks Tesseract for English plus each household language', function (array $languages, string $expected): void {
    expect(Ocr::languagesFor($languages))->toBe($expected);
})->with([
    'no members yet' => [[], 'eng'],
    'English only' => [[Language::English], 'eng'],
    'Vietnamese, listed twice' => [[Language::Vietnamese, Language::English, Language::Vietnamese], 'eng+vie'],
    'all three' => [[Language::Spanish, Language::Vietnamese], 'eng+spa+vie'],
]);
