<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Letterbridge\Domain\Household\HouseholdRole;
use Symfony\Component\Finder\SplFileInfo;

/*
 * Screen readers only connect an error message to its field if the field
 * points at it: aria-describedby="<name>-error" (the id <x-field-error> gives
 * the message) and aria-invalid="true". Hint text under a field is linked the
 * same way, so aria-describedby can hold both: "<name>-hint <name>-error".
 *
 * Each test submits a form with empty fields, lets the app's own validation
 * send the person back, and checks the form page they land on.
 */

/**
 * Every view with <x-field-error>, and the fields the tests below cover in it.
 *
 * @return array<string, list<string>>
 */
function formFields(): array
{
    return [
        'auth/login' => ['email', 'password'],
        'auth/register' => ['name', 'email', 'locale', 'password'],
        'auth/forgot-password' => ['email'],
        'auth/reset-password' => ['email', 'password'],
        'households/create' => ['name', 'timezone'],
        'households/show' => ['email', 'role', 'language', 'timezone'],
        'members/edit' => ['role', 'language', 'timezone'],
        'members/remove' => ['member'],
        'documents/create' => ['document'],
        'documents/review' => ['document_type', 'counterparty', 'amount', 'due_date', 'account_reference', 'action_required'],
        'api-tokens/index' => ['name', 'abilities'],
    ];
}

/**
 * Submits the form at $formUrl to $action and returns the form page shown afterwards.
 *
 * @param  array<string, string>  $data
 */
function formAfterFailedSubmit(string $formUrl, string $method, string $action, array $data = []): TestResponse
{
    test()->from($formUrl)->call($method, $action, $data)->assertRedirect($formUrl);

    return test()->get($formUrl)->assertOk();
}

/**
 * The opening tag of the form control called $name, of the "Remove"
 * button, which shows the member form's own error, or of the fieldset that
 * groups the token abilities' checkboxes.
 */
function controlTag(TestResponse $page, string $name): string
{
    $pattern = match ($name) {
        'member' => '/<button\b[^>]*class="danger"[^>]*>/',
        'abilities' => '/<fieldset\b[^>]*>/',
        default => '/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($name, '/').'"[^>]*>/',
    };

    preg_match($pattern, (string) $page->getContent(), $match);

    return $match[0] ?? '';
}

/**
 * The ids an opening tag points at with aria-describedby.
 *
 * @return list<string>
 */
function describedBy(string $tag): array
{
    preg_match('/\baria-describedby="([^"]*)"/', $tag, $match);

    return preg_split('/\s+/', $match[1] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];
}

/**
 * @param  list<string>  $fields
 */
function expectErrorsLinked(TestResponse $page, array $fields): void
{
    foreach ($fields as $field) {
        $tag = controlTag($page, $field);

        expect(describedBy($tag))->toContain("{$field}-error")
            ->and((string) $page->getContent())->toContain("id=\"{$field}-error\"");

        // A button is not a field, so it cannot be "invalid".
        if ($field !== 'member') {
            expect($tag)->toContain('aria-invalid="true"');
        }
    }
}

it('links errors to their fields on the guest forms', function (string $view, string $formUrl, string $action, array $data): void {
    expectErrorsLinked(formAfterFailedSubmit($formUrl, 'POST', $action, $data), formFields()[$view]);
})->with([
    'log in' => ['auth/login', '/login', '/login', []],
    'register' => ['auth/register', '/register', '/register', []],
    'forgot password' => ['auth/forgot-password', '/forgot-password', '/forgot-password', []],
    'reset password' => ['auth/reset-password', '/reset-password/a-token', '/reset-password', ['token' => 'a-token']],
]);

it('links errors to their fields on the household creation form', function (): void {
    $this->actingAs(User::factory()->create());

    $page = formAfterFailedSubmit(route('households.create'), 'POST', route('households.store'));

    expectErrorsLinked($page, formFields()['households/create']);
});

it('links errors to their fields on the invite form', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $this->actingAs($helper);

    $page = formAfterFailedSubmit(route('households.show', $household), 'POST', route('households.invitations.store', $household));

    expectErrorsLinked($page, formFields()['households/show']);
});

it('links errors to their fields on the member settings form', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $member = $household->memberFor($helper);
    $this->actingAs($helper);

    $page = formAfterFailedSubmit(route('households.members.edit', [$household, $member]), 'PATCH', route('households.members.update', [$household, $member]));

    expectErrorsLinked($page, ['role', 'language', 'timezone']);
});

it('links the removal error to the remove button', function (): void {
    // The only Helper cannot remove themselves, so this fails with the form's own error.
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $member = $household->memberFor($helper);
    $this->actingAs($helper);

    $page = formAfterFailedSubmit(route('households.members.remove', [$household, $member]), 'DELETE', route('households.members.destroy', [$household, $member]));

    expectErrorsLinked($page, ['member']);
});

it('links errors to their fields on the upload form', function (): void {
    [$household, $member] = householdWith(HouseholdRole::Member);
    $this->actingAs($member);

    $page = formAfterFailedSubmit(route('households.documents.create', $household), 'POST', route('households.documents.store', $household));

    expectErrorsLinked($page, formFields()['documents/create']);
});

it('links errors to their fields on the review form', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $document = documentAwaitingReview($household);
    $this->actingAs($helper);

    $page = formAfterFailedSubmit(route('households.documents.review', [$household, $document]), 'POST', route('households.documents.confirm', [$household, $document]), [
        'document_type' => 'spaceship',
        'counterparty' => str_repeat('a', 256),
        'amount' => 'lots',
        'due_date' => 'soon',
        'account_reference' => str_repeat('1', 65),
        'action_required' => str_repeat('a', 501),
    ]);

    expectErrorsLinked($page, formFields()['documents/review']);
});

it('links errors to their fields on the API token form', function (): void {
    [, $member] = householdWith(HouseholdRole::Member);
    $this->actingAs($member);

    $page = formAfterFailedSubmit(route('api-tokens.index'), 'POST', route('api-tokens.store'));

    expectErrorsLinked($page, formFields()['api-tokens/index']);
});

it('does not mark fields as invalid when there are no errors', function (): void {
    $page = (string) $this->get('/register')->getContent();

    expect($page)->not->toContain('aria-invalid')
        ->and($page)->not->toContain('-error');
});

/**
 * Every view with hint text under a field, and how to get a page that shows it.
 *
 * @return array<string, Closure(): TestResponse>
 */
function hintPages(): array
{
    return [
        'auth/register' => fn (): TestResponse => test()->get('/register'),
        'households/create' => function (): TestResponse {
            test()->actingAs(User::factory()->create());

            return test()->get(route('households.create'));
        },
        'households/show' => function (): TestResponse {
            [$household, $helper] = householdWith(HouseholdRole::Helper);

            return test()->actingAs($helper)->get(route('households.show', $household));
        },
        'documents/create' => function (): TestResponse {
            [$household, $member] = householdWith(HouseholdRole::Member);

            return test()->actingAs($member)->get(route('households.documents.create', $household));
        },
        'documents/review' => function (): TestResponse {
            [$household, $helper] = householdWith(HouseholdRole::Helper);

            return test()->actingAs($helper)->get(route('households.documents.review', [$household, documentAwaitingReview($household)]));
        },
        'api-tokens/created' => function (): TestResponse {
            [, $member] = householdWith(HouseholdRole::Member);

            return test()->actingAs($member)->post(route('api-tokens.store'), ['name' => 'Phone', 'abilities' => ['obligations:read']]);
        },
    ];
}

it('links every hint to its field', function (string $view): void {
    $page = (string) hintPages()[$view]()->assertSuccessful()->getContent();

    preg_match_all('/<p class="hint"[^>]*>/', $page, $hints);
    preg_match_all('/<(?:input|select|textarea)\b[^>]*>/', $page, $fields);
    $linked = collect($fields[0])->flatMap(fn (string $tag): array => describedBy($tag))->all();

    expect($hints[0])->not->toBeEmpty();

    foreach ($hints[0] as $hint) {
        preg_match('/\bid="([^"]+)"/', $hint, $id);

        expect($id[1] ?? null)->not->toBeNull("A hint on {$view} has no id: {$hint}")
            ->and($linked)->toContain($id[1] ?? '');
    }
})->with(array_keys(hintPages()));

it('covers every view that shows a hint', function (): void {
    $found = collect(File::allFiles(resource_path('views')))
        ->filter(fn (SplFileInfo $file): bool => str_contains($file->getContents(), 'class="hint"'))
        ->map(fn (SplFileInfo $file): string => Str::of($file->getRelativePathname())->before('.blade.php')->toString())
        ->sort()->values()->all();

    // If this fails, a view gained hint text: give it an id, link it to its field, and add the view to hintPages().
    expect($found)->toBe(collect(array_keys(hintPages()))->sort()->values()->all());
});

it('covers every view that shows field errors', function (): void {
    $found = collect(File::allFiles(resource_path('views')))
        ->mapWithKeys(function (SplFileInfo $file): array {
            preg_match_all('/<x-field-error name="([a-z_]+)" \/>/', $file->getContents(), $matches);
            $view = Str::of($file->getRelativePathname())->before('.blade.php')->toString();

            return $matches[1] === [] ? [] : [$view => $matches[1]];
        })
        ->sortKeys()
        ->all();

    // If this fails, a form gained a field error: link it to its field and add it to formFields().
    expect($found)->toEqual(collect(formFields())->sortKeys()->all());
});
