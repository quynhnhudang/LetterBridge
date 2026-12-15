<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Console\Scheduling\Event as ScheduledEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Route;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * The API (D23, D24): deadlines and letter statuses, for personal access
 * tokens with the right ability, under the same rules as the web pages.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->household->update(['timezone' => 'America/Los_Angeles']);
    $this->member = addToHousehold($this->household, HouseholdRole::Member);

    // Due January 15, 2027 in Los Angeles: the end of that day is 07:59:59 UTC on the 16th.
    $this->obligation = Obligation::factory()->for($this->household)->create([
        'due_at' => '2027-01-16 07:59:59',
        'amount_cents' => 8712,
        'account_last4' => '0093',
        'counterparty_id' => Counterparty::query()->create(['household_id' => $this->household->id, 'name' => 'Sample Power Co.'])->id,
    ]);
});

/**
 * @param  list<string>  $abilities
 */
function tokenFor(User $user, array $abilities = ['obligations:read', 'obligations:write'], ?DateTimeInterface $expiresAt = null): string
{
    return $user->createToken('test script', $abilities, $expiresAt ?? now()->addDays(90))->plainTextToken;
}

/**
 * One API request with only this token: the test client otherwise keeps
 * the previous request's user and headers.
 */
function api(string $method, string $uri, ?string $token = null): TestResponse
{
    app('auth')->forgetGuards();
    $test = test()->flushHeaders();

    if ($token !== null) {
        $test->withToken($token);
    }

    return $test->json($method, $uri);
}

function obligationsUrl(?string $status = null): string
{
    return route('api.households.obligations.index', array_filter([test()->household, 'status' => $status]));
}

it('lists the household\'s open deadlines with the facts the deadlines page shows', function (): void {
    api('GET', obligationsUrl(), tokenFor($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => $this->obligation->id,
            'document_id' => $this->obligation->document_id,
            'type' => 'bill',
            'status' => 'open',
            'counterparty' => 'Sample Power Co.',
            'due_date' => '2027-01-15',
            'due_at' => '2027-01-16T07:59:59Z',
            'amount_cents' => 8712,
            'amount' => '$87.12',
            'account_last4' => '0093',
            'status_changed_at' => null,
        ]]]);
});

it('filters by status, and rejects an unknown one', function (): void {
    $done = Obligation::factory()->for($this->household)->create(['status' => ObligationStatus::Done]);
    $token = tokenFor($this->member);

    api('GET', obligationsUrl('done'), $token)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $done->id);
    api('GET', obligationsUrl('lost'), $token)->assertUnprocessable()->assertJsonValidationErrors('status');
});

it('shows one deadline', function (): void {
    api('GET', route('api.households.obligations.show', [$this->household, $this->obligation]), tokenFor($this->member))
        ->assertOk()
        ->assertJsonPath('data.id', $this->obligation->id)
        ->assertJsonPath('data.due_date', '2027-01-15');
});

it('shows a letter\'s status, never its file name', function (): void {
    $document = Document::query()->findOrFail($this->obligation->document_id);

    $response = api('GET', route('api.households.documents.show', [$this->household, $document]), tokenFor($this->member))
        ->assertOk()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.obligation_id', $this->obligation->id);

    expect(array_keys($response->json('data')))->toBe(['id', 'status', 'failure_reason', 'page_count', 'uploaded_at', 'obligation_id'])
        ->and((string) $response->getContent())->not->toContain($document->original_name);
});

it('lists the households the token\'s owner belongs to, with their role', function (): void {
    api('GET', route('api.households.index'), tokenFor($this->member))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id' => $this->household->id,
            'name' => $this->household->name,
            'timezone' => 'America/Los_Angeles',
            'role' => 'member',
        ]]]);
});

it('lets any member mark a deadline done, logged like on the web', function (): void {
    api('POST', route('api.households.obligations.done', [$this->household, $this->obligation]), tokenFor($this->member))
        ->assertOk()
        ->assertJsonPath('data.status', 'done');

    $entry = ActivityLog::query()->where('action', ActivityAction::ObligationDone)->sole();
    expect($this->obligation->refresh()->status)->toBe(ObligationStatus::Done)
        ->and($entry->actor_id)->toBe($this->member->id)
        ->and($entry->subject_id)->toBe($this->obligation->id);
});

it('marks actions taken through the API in the activity log, unlike the same action on the web', function (): void {
    $other = Obligation::factory()->for($this->household)->create();

    api('POST', route('api.households.obligations.dismiss', [$this->household, $this->obligation]), tokenFor($this->helper))->assertOk();
    app('auth')->forgetGuards();
    $this->flushHeaders()->actingAs($this->helper)->post(route('households.obligations.dismiss', [$this->household, $other]));

    $metadata = fn (Obligation $obligation): mixed => ActivityLog::query()
        ->where('action', ActivityAction::ObligationDismissed)
        ->where('subject_id', $obligation->id)
        ->sole()
        ->metadata;

    expect($metadata($this->obligation))->toBe(['via' => 'api'])
        ->and($metadata($other))->toBeNull();
});

it('answers 409 when the deadline was already changed', function (): void {
    $this->obligation->update(['status' => ObligationStatus::Dismissed]);

    api('POST', route('api.households.obligations.done', [$this->household, $this->obligation]), tokenFor($this->member))
        ->assertConflict()
        ->assertJsonPath('message', 'Someone already marked that deadline done or dismissed it.');
});

it('lets only Helpers dismiss a deadline', function (): void {
    $url = route('api.households.obligations.dismiss', [$this->household, $this->obligation]);

    api('POST', $url, tokenFor($this->member))->assertForbidden();
    expect($this->obligation->refresh()->status)->toBe(ObligationStatus::Open);

    api('POST', $url, tokenFor($this->helper))->assertOk()->assertJsonPath('data.status', 'dismissed');
});

it('needs the write ability to change a deadline, and the read ability to see one', function (): void {
    $readOnly = tokenFor($this->member, ['obligations:read']);
    $writeOnly = tokenFor($this->member, ['obligations:write']);

    api('POST', route('api.households.obligations.done', [$this->household, $this->obligation]), $readOnly)->assertForbidden();
    api('GET', obligationsUrl(), $writeOnly)->assertForbidden();
    api('GET', route('api.households.index'), $writeOnly)->assertForbidden();

    expect($this->obligation->refresh()->status)->toBe(ObligationStatus::Open)
        ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDone)->count())->toBe(0);
});

it('refuses requests without a valid token, in JSON', function (?string $token): void {
    api('GET', obligationsUrl(), $token)
        ->assertUnauthorized()
        ->assertExactJson(['message' => 'Unauthenticated.']);
})->with([
    'no token' => [null],
    'a made-up token' => ['1|not-a-real-token'],
]);

it('does not accept the browser session, only tokens', function (): void {
    $this->actingAs($this->member);

    $this->getJson(obligationsUrl())->assertUnauthorized();
});

it('stops accepting a token once it expires', function (): void {
    $token = tokenFor($this->member);

    $this->travel(89)->days();
    api('GET', obligationsUrl(), $token)->assertOk();

    $this->travel(2)->days();
    api('GET', obligationsUrl(), $token)->assertUnauthorized();
});

it('stops accepting a revoked token', function (): void {
    $token = tokenFor($this->member);
    $this->member->tokens()->delete();

    api('GET', obligationsUrl(), $token)->assertUnauthorized();
});

it('gives a removed member\'s token nothing', function (): void {
    $token = tokenFor($this->member);
    $this->household->memberFor($this->member)?->delete();

    api('GET', obligationsUrl(), $token)->assertNotFound();
    api('GET', route('api.households.index'), $token)->assertOk()->assertExactJson(['data' => []]);
});

it('answers 404 in JSON for a deadline that does not exist', function (): void {
    api('GET', route('api.households.obligations.show', [$this->household, '01a27779-0000-7000-8000-000000000000']), tokenFor($this->member))
        ->assertNotFound()
        ->assertJsonStructure(['message']);
});

it('records when a token was last used', function (): void {
    $token = tokenFor($this->member);
    expect(PersonalAccessToken::findToken($token)?->last_used_at)->toBeNull();

    api('GET', obligationsUrl(), $token)->assertOk();

    expect(PersonalAccessToken::findToken($token)?->last_used_at)->not->toBeNull();
});

it('limits each token to 60 requests a minute', function (): void {
    $token = tokenFor($this->member);
    $other = tokenFor($this->member);

    foreach (range(1, 60) as $ignored) {
        api('GET', route('api.households.index'), $token)->assertOk();
    }

    api('GET', route('api.households.index'), $token)->assertTooManyRequests();
    api('GET', route('api.households.index'), $other)->assertOk();
});

it('deletes expired tokens every day, a day after they expire', function (): void {
    $events = collect(app(Schedule::class)->events())
        ->filter(fn (ScheduledEvent $event): bool => str_contains((string) $event->command, 'sanctum:prune-expired'));

    expect($events)->toHaveCount(1)
        ->and((string) $events->first()?->command)->toContain('--hours=24')
        ->and($events->first()?->expression)->toBe('0 0 * * *');
});

it('reads only deadlines and statuses: no letter text, fields or uploads', function (): void {
    $uris = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->uri(), 'api/'))
        ->map(fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri())
        ->sort()->values()->all();

    expect($uris)->toBe([
        'GET|HEAD api/v1/households',
        'GET|HEAD api/v1/households/{household}/documents/{document}',
        'GET|HEAD api/v1/households/{household}/obligations',
        'GET|HEAD api/v1/households/{household}/obligations/{obligation}',
        'POST api/v1/households/{household}/obligations/{obligation}/dismiss',
        'POST api/v1/households/{household}/obligations/{obligation}/done',
    ]);
});

it('shows the status of a letter that is still being read', function (): void {
    $document = Document::factory()->for($this->household)->create(['status' => DocumentStatus::Reading]);

    api('GET', route('api.households.documents.show', [$this->household, $document]), tokenFor($this->member))
        ->assertOk()
        ->assertJsonPath('data.status', 'reading')
        ->assertJsonPath('data.obligation_id', null);
});
