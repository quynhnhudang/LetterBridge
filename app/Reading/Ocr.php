<?php

declare(strict_types=1);

namespace App\Reading;

use Letterbridge\Domain\Language;

/**
 * Optical character recognition with Tesseract.
 */
final readonly class Ocr
{
    public function __construct(private ToolRunner $tools) {}

    /**
     * Tesseract reads better when told which languages to expect. English is
     * always included, because many letters mix English with another language.
     *
     * @param  iterable<Language>  $languages
     */
    public static function languagesFor(iterable $languages): string
    {
        $codes = ['eng'];

        foreach ($languages as $language) {
            $codes[] = match ($language) {
                Language::English => 'eng',
                Language::Vietnamese => 'vie',
                Language::Spanish => 'spa',
            };
        }

        $codes = array_unique($codes);
        sort($codes);

        return implode('+', $codes);
    }

    /**
     * @param  string  $languages  as returned by languagesFor(), such as "eng+vie"
     *
     * @throws ToolFailed
     */
    public function read(string $image, string $languages): string
    {
        return $this->tools->run(['tesseract', $image, 'stdout', '-l', $languages], 90);
    }
}
