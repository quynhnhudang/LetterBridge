<?php

declare(strict_types=1);

use Letterbridge\Domain\Extraction\InvalidValue;
use Letterbridge\Domain\Extraction\Money;

it('parses amounts as letters write them, into whole cents', function (string $text, int $cents): void {
    expect(Money::parse($text)->cents)->toBe($cents);
})->with([
    'with dollar sign and comma' => ['$1,234.56', 123_456],
    'no dollar sign' => ['1234.56', 123_456],
    'whole dollars' => ['$45', 4_500],
    'one decimal' => ['45.5', 4_550],
    'space after the sign' => ['$ 87.12', 8_712],
    'surrounding spaces' => ['  $0.99 ', 99],
    'millions' => ['$1,000,000.00', 100_000_000],
    'zero' => ['$0.00', 0],
]);

it('rejects text that is not a plain positive amount', function (string $text): void {
    Money::parse($text);
})->with([
    'negative' => ['-$5.00'],
    'minus after the sign' => ['$-5.00'],
    'three decimals' => ['12.345'],
    'comma in the wrong place' => ['1,23.45'],
    'European format' => ['1.234,56'],
    'words' => ['twelve dollars'],
    'empty' => [''],
    'too large' => ['$1,000,000,000.00'],
])->throws(InvalidValue::class);

it('formats for people and for storage', function (): void {
    $money = Money::fromCents(123_405);

    expect($money->format())->toBe('$1,234.05')
        ->and($money->toDecimal())->toBe('1234.05')
        ->and(Money::fromCents(7)->format())->toBe('$0.07');
});

it('refuses negative cents', function (): void {
    Money::fromCents(-1);
})->throws(InvalidValue::class);
