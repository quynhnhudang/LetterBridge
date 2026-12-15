<?php

declare(strict_types=1);

use Letterbridge\Domain\Document\TextAmount;

it('counts words of two or more letters', function (string $text, int $words): void {
    expect(TextAmount::words($text))->toBe($words);
})->with([
    'an English sentence' => ['Amount due: $123.45. Due December 22.', 4],
    'Vietnamese with precomposed accents' => ['Hạn chót thanh toán', 4],
    'Vietnamese with combining accents' => ["Ha\u{0323}n cho\u{0301}t", 2],
    'Spanish' => ['Fecha de vencimiento: 22 de diciembre', 5],
    'empty' => ['', 0],
    'only whitespace' => ["  \n\f\t ", 0],
]);

it('does not count the noise OCR produces from a blank or blurred image', function (): void {
    expect(TextAmount::words("~ , . | ' - 1 l I : ; 0 \" ° _ = 4 / \\ ( )"))->toBe(0);
});

it('says whether a text reaches the minimum', function (): void {
    expect(TextAmount::isEnough('one two three', 3))->toBeTrue()
        ->and(TextAmount::isEnough('one two', 3))->toBeFalse();
});
