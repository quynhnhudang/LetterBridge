<?php

declare(strict_types=1);

use App\Mail\HouseholdInvitationMail;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Every string the interface shows must exist in every translation, and
 * every translated string must carry a review status: "machine" until a
 * person checks it, then "reviewed" (decision D19). English is the source
 * language: its JSON keys are the English text itself.
 */

/**
 * The string literal(s) starting at $offset, joined when concatenated with
 * a dot ("a\n".'b'), or null when the argument is not a plain string.
 */
function literalAt(string $source, int $offset): ?string
{
    $literal = '/\G\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/s';
    $value = null;

    while (preg_match($literal, $source, $match, 0, $offset) === 1) {
        $token = $match[1];
        $inner = substr($token, 1, -1);
        $value .= $token[0] === "'" ? str_replace(['\\\'', '\\\\'], ['\'', '\\'], $inner) : stripcslashes($inner);
        $offset += strlen($match[0]);

        if (preg_match('/\G\s*\.\s*(?=[\'"])/', $source, $dot, 0, $offset) !== 1) {
            break;
        }
        $offset += strlen($dot[0]);
    }

    return $value;
}

/**
 * @return list<string>
 */
function stringsPassedTo(string $source, string $callPattern): array
{
    preg_match_all('/'.$callPattern.'\(/', $source, $calls, PREG_OFFSET_CAPTURE);

    return array_values(array_filter(array_map(
        fn (array $call): ?string => literalAt($source, $call[1] + strlen($call[0])),
        $calls[0],
    ), fn (?string $key): bool => $key !== null && $key !== ''));
}

/**
 * Every JSON translation key the app can show: literal __(), trans_choice(),
 *
 * @lang() and Lang::get() calls in our code and in the Laravel views and
 * notifications we use, the messages of exceptions shown to people, and the
 * role names, which are translated from the enum.
 *
 * @return list<string>
 */
function translationKeys(): array
{
    $ours = collect([...File::allFiles(app_path()), ...File::allFiles(resource_path('views'))])
        ->map(fn (SplFileInfo $file): string => $file->getPathname());

    $laravel = collect([
        'Auth/Notifications/VerifyEmail.php',
        'Auth/Notifications/ResetPassword.php',
        'Notifications/resources/views/email.blade.php',
        'Mail/resources/views/html/message.blade.php',
        'Mail/resources/views/text/message.blade.php',
    ])->map(fn (string $file): string => base_path('vendor/laravel/framework/src/Illuminate/'.$file));

    $keys = $ours->merge($laravel)
        ->flatMap(fn (string $path): array => stringsPassedTo((string) file_get_contents($path), '(?<![\w>$])(?:__|trans_choice|@lang|Lang::get)'));

    // Exceptions whose messages are shown to people with __($e->getMessage()).
    $messages = collect([
        app_path('Uploads/DuplicateDocument.php'),
        app_path('Uploads/UnreadableImage.php'),
        base_path('src/Domain/Household/LastHelperRequired.php'),
    ])->flatMap(fn (string $path): array => stringsPassedTo((string) file_get_contents($path), 'new self'));

    $roles = collect(HouseholdRole::cases())->map(fn (HouseholdRole $role): string => $role->name);

    return $keys->merge($messages)->merge($roles)->unique()->sort()->values()->all();
}

/**
 * A language's PHP translation files, flattened: "validation.between.numeric".
 *
 * @return array<string, string>
 */
function phpTranslations(string $langPath, string $locale): array
{
    $flat = [];

    foreach (glob("{$langPath}/{$locale}/*.php") ?: [] as $file) {
        $lines = require $file;
        foreach (Arr::dot(is_array($lines) ? $lines : [], basename($file, '.php').'.') as $key => $value) {
            if (is_string($value)) {
                $flat[$key] = $value;
            }
        }
    }

    return $flat;
}

/**
 * @return array<string, string>
 */
function jsonTranslations(string $langPath, string $locale): array
{
    $file = "{$langPath}/{$locale}.json";

    return is_file($file) ? json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR) : [];
}

/**
 * The placeholders in a string, lower-cased.
 *
 * @return list<string>
 */
function placeholders(string $text): array
{
    // Laravel also fills :Attribute and :ATTRIBUTE, capitalised, so case does not matter.
    preg_match_all('/:[a-zA-Z_]+/', $text, $matches);
    $found = array_unique(array_map(strtolower(...), $matches[0]));
    sort($found);

    return $found;
}

/**
 * Everything wrong with one language's translations, as readable lines.
 *
 * @param  list<string>  $keys
 * @param  list<string>  $fields  form fields that show validation errors
 * @return list<string>
 */
function translationProblems(string $langPath, string $locale, array $keys, array $fields): array
{
    $problems = [];
    $json = jsonTranslations($langPath, $locale);
    $php = phpTranslations($langPath, $locale);
    $english = phpTranslations($langPath, 'en');

    foreach ($keys as $key) {
        if (($json[$key] ?? '') === '') {
            $problems[] = "missing: {$key}";
        } elseif (placeholders($json[$key]) !== placeholders($key)) {
            $problems[] = "placeholders differ: {$key}";
        }
    }

    foreach ($english as $key => $text) {
        if (($php[$key] ?? '') === '') {
            $problems[] = "missing: {$key}";
        } elseif (placeholders($php[$key]) !== placeholders($text)) {
            $problems[] = "placeholders differ: {$key}";
        }
    }

    foreach ($fields as $field) {
        if (! isset($php["validation.attributes.{$field}"])) {
            $problems[] = "missing field name: validation.attributes.{$field}";
        }
    }

    $translated = [...array_keys($json), ...array_keys($php)];
    $statusFile = "{$langPath}/review/{$locale}.json";
    $statuses = is_file($statusFile) ? json_decode((string) file_get_contents($statusFile), true, flags: JSON_THROW_ON_ERROR) : [];

    foreach ($translated as $key) {
        if (! in_array($statuses[$key] ?? null, ['machine', 'reviewed'], true)) {
            $problems[] = "no review status: {$key}";
        }
    }

    foreach (array_diff(array_keys($statuses), $translated) as $key) {
        $problems[] = "review status for a string that is not translated: {$key}";
    }

    return $problems;
}

/**
 * Fields that show validation errors, which need a translated name.
 *
 * @return list<string>
 */
function fieldsWithErrors(): array
{
    return collect(File::allFiles(resource_path('views')))
        ->flatMap(function (SplFileInfo $file): array {
            preg_match_all('/<x-field-error name="([a-z_]+)" \/>/', $file->getContents(), $matches);

            return $matches[1];
        })
        ->unique()->sort()->values()->all();
}

describe('the key collector', function (): void {
    it('finds keys in our views and code, Laravel\'s emails, shown exception messages and role names', function (): void {
        expect(translationKeys())
            ->toContain('Check what was found')
            ->toContain('Ready for review. We read 1 page.|Ready for review. We read :count pages.')
            ->toContain('Enter an amount like 1,234.56, with no minus sign.')
            ->toContain('Verify Email Address')
            ->toContain('All rights reserved.')
            ->toContain('This exact file has already been uploaded to your household.')
            ->toContain('Helper')
            ->toContain('Machine translation, not yet reviewed.');
    });

    it('joins concatenated strings and reads escapes', function (): void {
        expect(stringsPassedTo('@lang("Line one\n".\'it\\\'s two\', [])', '@lang'))->toBe(["Line one\nit's two"])
            ->and(stringsPassedTo('__($dynamic) . __(\'Static\')', '__'))->toBe(['Static']);
    });
});

describe('a translation', function (): void {
    beforeEach(function (): void {
        $this->langPath = sys_get_temp_dir().'/letterbridge-lang-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->langPath.'/en');
        File::ensureDirectoryExists($this->langPath.'/vi');
        File::ensureDirectoryExists($this->langPath.'/review');
        File::put($this->langPath.'/en/auth.php', "<?php return ['failed' => 'Wrong details.', 'throttle' => 'Wait :seconds seconds.'];");
    });

    afterEach(function (): void {
        File::deleteDirectory($this->langPath);
    });

    it('passes when complete and every string has a review status', function (): void {
        File::put($this->langPath.'/vi.json', json_encode(['Hello :name' => 'Xin chào :name']));
        File::put($this->langPath.'/vi/auth.php', "<?php return ['failed' => 'Sai.', 'throttle' => 'Chờ :seconds giây.'];");
        File::put($this->langPath.'/vi/validation.php', "<?php return ['attributes' => ['email' => 'email']];");
        File::put($this->langPath.'/review/vi.json', json_encode([
            'Hello :name' => 'machine', 'auth.failed' => 'reviewed', 'auth.throttle' => 'machine', 'validation.attributes.email' => 'machine',
        ]));

        expect(translationProblems($this->langPath, 'vi', ['Hello :name'], ['email']))->toBe([]);
    });

    it('reports missing strings, changed placeholders, missing field names and missing review statuses', function (): void {
        File::put($this->langPath.'/vi.json', json_encode(['Hello :name' => 'Xin chào']));
        File::put($this->langPath.'/vi/auth.php', "<?php return ['failed' => 'Sai.'];");
        File::put($this->langPath.'/review/vi.json', json_encode(['Hello :name' => 'machine', 'auth.failed' => 'maybe', 'Gone' => 'machine']));

        expect(translationProblems($this->langPath, 'vi', ['Hello :name', 'Bye'], ['email']))->toBe([
            'placeholders differ: Hello :name',
            'missing: Bye',
            'missing: auth.throttle',
            'missing field name: validation.attributes.email',
            'no review status: auth.failed',
            'review status for a string that is not translated: Gone',
        ]);
    });
});

it('has complete translations, each with a review status, for every language that has any', function (Language $language): void {
    $hasTranslation = is_file(lang_path("{$language->value}.json")) || is_dir(lang_path($language->value));

    expect($hasTranslation ? translationProblems(lang_path(), $language->value, translationKeys(), fieldsWithErrors()) : [])->toBe([]);
})->with(array_filter(Language::cases(), fn (Language $language): bool => $language !== Language::English));

describe('the machine-translation note', function (): void {
    beforeEach(function (): void {
        $this->langPath = sys_get_temp_dir().'/letterbridge-lang-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->langPath.'/review');
        app()->useLangPath($this->langPath);
        File::put($this->langPath.'/vi.json', json_encode(['Machine translation, not yet reviewed.' => 'Bản dịch máy, chưa được duyệt.']));
    });

    afterEach(function (): void {
        File::deleteDirectory($this->langPath);
    });

    it('shows, in the page\'s language, while any string is still a machine translation', function (): void {
        File::put($this->langPath.'/review/vi.json', json_encode(['Machine translation, not yet reviewed.' => 'machine']));

        $this->actingAs(User::factory()->create(['locale' => Language::Vietnamese]))->get('/dashboard')
            ->assertSee('<p class="translation-note" role="note">Bản dịch máy, chưa được duyệt.</p>', false);
    });

    it('disappears once every string is reviewed', function (): void {
        File::put($this->langPath.'/review/vi.json', json_encode(['Machine translation, not yet reviewed.' => 'reviewed']));

        $this->actingAs(User::factory()->create(['locale' => Language::Vietnamese]))->get('/dashboard')
            ->assertDontSee('translation-note');
    });

    it('is in emails too, in the reader\'s language', function (): void {
        File::put($this->langPath.'/review/vi.json', json_encode(['Machine translation, not yet reviewed.' => 'machine']));
        $invitation = HouseholdInvitation::factory()->create();

        expect((new HouseholdInvitationMail($invitation))->locale('vi')->render())->toContain('Bản dịch máy, chưa được duyệt.</em>')
            ->and((new HouseholdInvitationMail($invitation))->locale('en')->render())->not->toContain('Machine translation, not yet reviewed.');
    });

    it('never shows on English pages', function (): void {
        $this->actingAs(User::factory()->create(['locale' => Language::English]))->get('/dashboard')
            ->assertDontSee('translation-note');
    });
});
