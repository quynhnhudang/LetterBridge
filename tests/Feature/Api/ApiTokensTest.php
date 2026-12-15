<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Letterbridge\Domain\Household\HouseholdRole;

/*
 * The API tokens page (D24): any member creates tokens for themselves,
 * sees each one once, and can revoke it. Creating and revoking are logged
 * without the token's name or secret.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->member = addToHousehold($this->household, HouseholdRole::Member);
});

/**
 * @param  list<string>  $abilities
 */
function createTokenAs(User $user, string $name = 'Phone shortcut', array $abilities = ['obligations:read']): TestResponse
{
    return test()->actingAs($user)->post(route('api-tokens.store'), ['name' => $name, 'abilities' => $abilities]);
}

it('is linked from every page for signed-in people', function (): void {
    $this->actingAs($this->member)->get(route('households.show', $this->household))->assertSee(route('api-tokens.index'));
});

it('lets a Member create a token, shown once, that works for 90 days', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-02 12:00:00', new DateTimeZone('UTC')));

    $response = createTokenAs($this->member, 'Phone shortcut', ['obligations:read', 'obligations:write'])
        ->assertCreated()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('It will not be shown again.')
        ->assertSee('April 2, 2027');

    $token = PersonalAccessToken::query()->sole();
    preg_match('/id="new-token" type="text" value="([^"]+)"/', (string) $response->getContent(), $match);

    expect($token->tokenable_id)->toBe($this->member->id)
        ->and($token->name)->toBe('Phone shortcut')
        ->and($token->abilities)->toBe(['obligations:read', 'obligations:write'])
        ->and($token->expires_at?->toDateTimeString())->toBe('2027-04-02 12:00:00')
        ->and(PersonalAccessToken::findToken($match[1] ?? '')?->is($token))->toBeTrue();

    // The secret is in that one response only: not in the session, and not on the list page.
    expect(json_encode(session()->all()))->not->toContain($match[1] ?? 'missing');
    $this->get(route('api-tokens.index'))->assertSee('Phone shortcut')->assertDontSee($match[1] ?? 'missing');
});

it('logs creating a token without its name or secret', function (): void {
    createTokenAs($this->member, 'Secret project name');

    $entry = ActivityLog::query()->where('action', ActivityAction::TokenCreated)->sole();

    expect($entry->household_id)->toBe($this->household->id)
        ->and($entry->actor_id)->toBe($this->member->id)
        ->and($entry->subject_type)->toBe('PersonalAccessToken')
        ->and($entry->metadata)->toBe(['abilities' => 'obligations:read'])
        ->and(json_encode($entry->toArray()))->not->toContain('Secret project name');
});

it('needs a name and at least one known ability', function (array $input, string $field): void {
    $this->actingAs($this->member)
        ->from(route('api-tokens.index'))
        ->post(route('api-tokens.store'), $input)
        ->assertRedirect(route('api-tokens.index'))
        ->assertSessionHasErrors($field);

    expect(PersonalAccessToken::query()->count())->toBe(0);
})->with([
    'no name' => [['name' => '', 'abilities' => ['obligations:read']], 'name'],
    'no abilities' => [['name' => 'Script'], 'abilities'],
    'an unknown ability' => [['name' => 'Script', 'abilities' => ['*']], 'abilities.0'],
    'a repeated ability' => [['name' => 'Script', 'abilities' => ['obligations:read', 'obligations:read']], 'abilities.0'],
]);

it('says in plain words that an ability must be chosen', function (): void {
    $this->actingAs($this->member)->from(route('api-tokens.index'))->post(route('api-tokens.store'), ['name' => 'Script']);

    $this->get(route('api-tokens.index'))->assertSee('Choose at least one thing this token may do.');
});

it('refuses tokens to people who are not in a household', function (): void {
    $loner = User::factory()->create();

    $this->actingAs($loner)->get(route('api-tokens.index'))->assertOk()->assertSee('You need to be in a household');
    createTokenAs($loner)->assertForbidden();

    expect(PersonalAccessToken::query()->count())->toBe(0);
});

it('lets people revoke their own tokens, and logs it', function (): void {
    createTokenAs($this->member);
    $token = PersonalAccessToken::query()->sole();

    $this->actingAs($this->member)
        ->delete(route('api-tokens.destroy', $token->id))
        ->assertRedirect(route('api-tokens.index'));

    expect(PersonalAccessToken::query()->count())->toBe(0)
        ->and(ActivityLog::query()->where('action', ActivityAction::TokenRevoked)->sole()->subject_id)->toBe((string) $token->id);
});

it('hides other people\'s tokens: listing, revoking', function (): void {
    createTokenAs($this->helper, 'Helper script');
    $theirs = PersonalAccessToken::query()->sole();

    $this->actingAs($this->member)->get(route('api-tokens.index'))->assertDontSee('Helper script');
    $this->actingAs($this->member)->delete(route('api-tokens.destroy', $theirs->id))->assertNotFound();

    expect($theirs->fresh())->not->toBeNull()
        ->and(ActivityLog::query()->where('action', ActivityAction::TokenRevoked)->count())->toBe(0);
});

it('shows when each token was last used and when it stops working', function (): void {
    $this->travelTo(new DateTimeImmutable('2027-01-02 12:00:00', new DateTimeZone('UTC')));
    createTokenAs($this->member, 'Unused');

    $this->actingAs($this->member)->get(route('api-tokens.index'))
        ->assertSeeInOrder(['Unused', 'See deadlines and letter statuses', 'Never', 'April 2, 2027']);
});

it('is only for signed-in people', function (): void {
    $this->get(route('api-tokens.index'))->assertRedirect(route('login'));
    $this->post(route('api-tokens.store'), ['name' => 'x', 'abilities' => ['obligations:read']])->assertRedirect(route('login'));
});
