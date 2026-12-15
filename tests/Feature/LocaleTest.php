<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\File;
use Letterbridge\Domain\Language;

/*
 * <html lang> must name the language the text is really in: screen readers
 * choose their voice from it. Until a translation file exists for a user's
 * language, pages are in English and must say so.
 */

beforeEach(function (): void {
    // An empty translations folder, so tests control which translations "exist".
    $this->langPath = sys_get_temp_dir().'/letterbridge-lang-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->langPath);
    app()->useLangPath($this->langPath);
});

afterEach(function (): void {
    File::deleteDirectory($this->langPath);
});

it('applies the signed-in user\'s language to the app', function (Language $language): void {
    $this->actingAs(User::factory()->create(['locale' => $language]))->get('/dashboard')->assertOk();

    expect(app()->getLocale())->toBe($language->value);
})->with(Language::cases());

it('marks pages as English while there is no translation for the user\'s language', function (Language $language): void {
    $this->actingAs(User::factory()->create(['locale' => $language]))
        ->get('/dashboard')
        ->assertSee('<html lang="en">', escape: false);
})->with(Language::cases());

it('marks pages with the user\'s language once a translation file exists', function (): void {
    File::put($this->langPath.'/vi.json', '{}');

    $this->actingAs(User::factory()->create(['locale' => Language::Vietnamese]))
        ->get('/dashboard')
        ->assertSee('<html lang="vi">', escape: false);
});

it('also accepts a translation folder', function (): void {
    File::ensureDirectoryExists($this->langPath.'/es');

    $this->actingAs(User::factory()->create(['locale' => Language::Spanish]))
        ->get('/dashboard')
        ->assertSee('<html lang="es">', escape: false);
});

it('uses the default language for guests', function (): void {
    $this->get('/login')->assertSee('<html lang="en">', escape: false);
});
