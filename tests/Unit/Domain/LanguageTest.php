<?php

declare(strict_types=1);

use Letterbridge\Domain\Language;

it('supports English, Vietnamese and Spanish by locale code', function (string $code, Language $expected): void {
    expect(Language::from($code))->toBe($expected);
})->with([
    ['en', Language::English],
    ['vi', Language::Vietnamese],
    ['es', Language::Spanish],
]);

it('rejects a locale code it does not support', function (): void {
    expect(Language::tryFrom('fr'))->toBeNull();
});

it('names each language in that language', function (): void {
    expect(Language::English->nativeName())->toBe('English')
        ->and(Language::Vietnamese->nativeName())->toBe('Tiếng Việt')
        ->and(Language::Spanish->nativeName())->toBe('Español');
});
