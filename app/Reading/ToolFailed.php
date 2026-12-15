<?php

declare(strict_types=1);

namespace App\Reading;

use RuntimeException;

/**
 * A reading tool (pdfinfo, pdftotext, pdftoppm or tesseract) failed or took
 * too long. The message names only the tool and its exit code: never its
 * output, which can contain the letter's text, and never the command line.
 */
final class ToolFailed extends RuntimeException
{
    public static function exited(string $tool, ?int $exitCode): self
    {
        return new self("{$tool} failed with exit code ".($exitCode ?? 'unknown').'.');
    }

    public static function timedOut(string $tool, int $seconds): self
    {
        return new self("{$tool} took longer than {$seconds} seconds and was stopped.");
    }

    public static function unexpectedOutput(string $tool): self
    {
        return new self("{$tool} gave output in a form Letterbridge does not understand.");
    }
}
