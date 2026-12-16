<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Models\Obligation;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * Every route that touches household data must answer 404 to anyone outside
 * that household: the same answer as for a record that does not exist, so an
 * outsider cannot even learn that it exists.
 *
 * "Ours" is the signed-in user's household, where they are a Helper, so
 * these tests prove that being a Helper somewhere grants nothing elsewhere.
 */

beforeEach(function (): void {
    Mail::fake();

    [$this->ours, $this->me] = householdWith(HouseholdRole::Helper);
    [$this->theirs, $theirHelper] = householdWith(HouseholdRole::Helper);

    $this->theirMember = $this->theirs->memberFor($theirHelper);
    $this->theirDocument = Document::factory()->for($this->theirs)->create();
    $this->ourDocument = Document::factory()->for($this->ours)->create();

    $this->actingAs($this->me);
});

describe('another household\'s pages', function (): void {
    it('hides the household page', function (): void {
        $this->get(route('households.show', $this->theirs))->assertNotFound();
    });

    it('answers exactly like a household that does not exist', function (): void {
        $missing = $this->get(route('households.show', (string) Str::uuid7()));
        $theirs = $this->get(route('households.show', $this->theirs));

        expect($theirs->status())->toBe(404)
            ->and($missing->status())->toBe(404);
    });

    it('hides them from someone who belongs to no household at all', function (): void {
        $this->actingAs(User::factory()->create())
            ->get(route('households.show', $this->theirs))
            ->assertNotFound();
    });
});

describe('changing another household', function (): void {
    it('cannot send invitations from it', function (): void {
        $this->post(route('households.invitations.store', $this->theirs), [
            'email' => 'someone@example.test',
            'role' => 'helper',
            'language' => 'en',
            'timezone' => 'UTC',
        ])->assertNotFound();

        expect(HouseholdInvitation::count())->toBe(0);
        Mail::assertNothingOutgoing();
    });

    it('cannot change its members', function (): void {
        $this->patch(route('households.members.update', [$this->theirs, $this->theirMember]), [
            'role' => 'member',
            'language' => 'vi',
            'timezone' => 'UTC',
        ])->assertNotFound();

        expect($this->theirMember->fresh()?->role)->toBe(HouseholdRole::Helper);
    });

    it('cannot remove its members', function (): void {
        $this->delete(route('households.members.destroy', [$this->theirs, $this->theirMember]))->assertNotFound();

        expect(HouseholdMember::query()->whereKey($this->theirMember->id)->exists())->toBeTrue();
    });

    it('cannot upload into it', function (): void {
        $this->post(route('households.documents.store', $this->theirs), [
            'document' => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\n% synthetic\n%%EOF\n"),
        ])->assertNotFound();

        expect($this->theirs->documents()->count())->toBe(1);
    });
});

describe('another household\'s documents', function (): void {
    it('does not list them on our household page', function (): void {
        $this->get(route('households.show', $this->ours))
            ->assertOk()
            ->assertSee($this->ourDocument->original_name)
            ->assertDontSee($this->theirDocument->original_name)
            ->assertDontSee($this->theirDocument->id);
    });

    it('cannot retry reading them, through their URL or ours', function (): void {
        $this->theirDocument->forceFill(['status' => DocumentStatus::Failed, 'failure_reason' => ReadFailure::ProcessingError])->save();

        $this->post(route('households.documents.retry', [$this->theirs, $this->theirDocument]))->assertNotFound();
        $this->post(route('households.documents.retry', [$this->ours, $this->theirDocument]))->assertNotFound();

        expect($this->theirDocument->refresh()->status)->toBe(DocumentStatus::Failed);
    });

    it('cannot review or confirm them, through their URL or ours', function (): void {
        $this->theirDocument->forceFill(['status' => DocumentStatus::NeedsReview])->save();
        $answers = ['document_type' => 'bill', 'counterparty' => 'Sample Power Co.'];

        $this->get(route('households.documents.review', [$this->theirs, $this->theirDocument]))->assertNotFound();
        $this->get(route('households.documents.review', [$this->ours, $this->theirDocument]))->assertNotFound();
        $this->post(route('households.documents.confirm', [$this->theirs, $this->theirDocument]), $answers)->assertNotFound();
        $this->post(route('households.documents.confirm', [$this->ours, $this->theirDocument]), $answers)->assertNotFound();

        expect($this->theirDocument->refresh()->status)->toBe(DocumentStatus::NeedsReview)
            ->and(Obligation::count())->toBe(0);
    });

    it('cannot reopen them, through their URL or ours', function (): void {
        $this->theirDocument->forceFill(['status' => DocumentStatus::Confirmed])->save();

        $this->get(route('households.documents.reopen', [$this->theirs, $this->theirDocument]))->assertNotFound();
        $this->get(route('households.documents.reopen', [$this->ours, $this->theirDocument]))->assertNotFound();
        $this->post(route('households.documents.reopen.store', [$this->theirs, $this->theirDocument]))->assertNotFound();
        $this->post(route('households.documents.reopen.store', [$this->ours, $this->theirDocument]))->assertNotFound();

        expect($this->theirDocument->refresh()->status)->toBe(DocumentStatus::Confirmed);
    });

    it('writes nothing to the activity log when access is refused', function (): void {
        $before = ActivityLog::count();
        $this->theirDocument->forceFill(['status' => DocumentStatus::Failed, 'failure_reason' => ReadFailure::ProcessingError])->save();
        $this->post(route('households.documents.retry', [$this->theirs, $this->theirDocument]));

        $this->get(route('households.documents.download', [$this->theirs, $this->theirDocument]));
        $this->get(route('households.documents.download', [$this->ours, $this->theirDocument]));

        expect(ActivityLog::count())->toBe($before);
    });
});

describe('another household\'s deadlines', function (): void {
    beforeEach(function (): void {
        $this->theirObligation = Obligation::factory()->for($this->theirs)->create(['account_last4' => '7731']);
    });

    it('does not show them in our list', function (): void {
        $this->get(route('households.obligations.index', $this->ours))->assertOk()->assertDontSee('7731');
    });

    it('cannot mark them done or dismiss them, through their URL or ours', function (): void {
        foreach (['done', 'dismiss'] as $action) {
            $this->post(route("households.obligations.{$action}", [$this->theirs, $this->theirObligation]))->assertNotFound();
            $this->post(route("households.obligations.{$action}", [$this->ours, $this->theirObligation]))->assertNotFound();
        }

        expect($this->theirObligation->refresh()->status)->toBe(ObligationStatus::Open)
            ->and(ActivityLog::query()->where('subject_id', $this->theirObligation->id)->count())->toBe(0);
    });
});

describe('another household\'s activity', function (): void {
    it('does not appear in ours', function (): void {
        ActivityLog::create([
            'household_id' => $this->theirs->id, 'actor_id' => null, 'action' => ActivityAction::ObligationDismissed,
            'subject_type' => 'Obligation', 'subject_id' => 'theirs', 'ip' => null,
        ]);

        $this->get(route('households.activity.index', $this->ours))->assertOk()->assertDontSee('dismissed a deadline');
    });
});

describe('another household through the API', function (): void {
    beforeEach(function (): void {
        $this->theirObligation = Obligation::factory()->for($this->theirs)->create(['account_last4' => '7731']);
        $this->token = $this->me->createToken('test', ['obligations:read', 'obligations:write'], now()->addDay())->plainTextToken;
    });

    it('cannot list, read or change their deadlines, through their URL or ours', function (): void {
        $requests = [
            ['GET', route('api.households.obligations.index', $this->theirs)],
            ['GET', route('api.households.obligations.show', [$this->theirs, $this->theirObligation])],
            ['GET', route('api.households.obligations.show', [$this->ours, $this->theirObligation])],
            ['POST', route('api.households.obligations.done', [$this->theirs, $this->theirObligation])],
            ['POST', route('api.households.obligations.done', [$this->ours, $this->theirObligation])],
            ['POST', route('api.households.obligations.dismiss', [$this->theirs, $this->theirObligation])],
            ['POST', route('api.households.obligations.dismiss', [$this->ours, $this->theirObligation])],
        ];

        foreach ($requests as [$method, $uri]) {
            app('auth')->forgetGuards();
            $this->withToken($this->token)->json($method, $uri)->assertNotFound();
        }

        expect($this->theirObligation->refresh()->status)->toBe(ObligationStatus::Open)
            ->and(ActivityLog::query()->where('subject_id', $this->theirObligation->id)->count())->toBe(0);
    });

    it('answers exactly like a household, deadline or letter that does not exist', function (): void {
        config(['app.debug' => false]);
        $missing = '01a27779-0000-7000-8000-000000000000';

        $pairs = [
            [route('api.households.obligations.index', $this->theirs), route('api.households.obligations.index', $missing)],
            [route('api.households.obligations.show', [$this->ours, $this->theirObligation]), route('api.households.obligations.show', [$this->ours, $missing])],
            [route('api.households.documents.show', [$this->ours, $this->theirDocument]), route('api.households.documents.show', [$this->ours, $missing])],
        ];

        foreach ($pairs as [$theirs, $nowhere]) {
            app('auth')->forgetGuards();
            $theirResponse = $this->withToken($this->token)->getJson($theirs);
            app('auth')->forgetGuards();
            $missingResponse = $this->withToken($this->token)->getJson($nowhere);

            expect($theirResponse->status())->toBe(404)
                ->and($missingResponse->status())->toBe(404)
                ->and($theirResponse->getContent())->toBe($missingResponse->getContent())
                ->and($theirResponse->json())->toBe(['message' => 'Not found.']);
        }
    });

    it('does not list their household or their deadlines among ours', function (): void {
        $this->withToken($this->token)->getJson(route('api.households.index'))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $this->ours->id);
        app('auth')->forgetGuards();
        $this->withToken($this->token)->getJson(route('api.households.obligations.index', $this->ours))->assertOk()->assertDontSee('7731');
    });
});

describe('mixing IDs between households', function (): void {
    it('cannot edit their member through our household URL', function (): void {
        $this->get(route('households.members.edit', [$this->ours, $this->theirMember]))->assertNotFound();
        $this->patch(route('households.members.update', [$this->ours, $this->theirMember]), [
            'role' => 'member', 'language' => 'en', 'timezone' => 'UTC',
        ])->assertNotFound();
        $this->delete(route('households.members.destroy', [$this->ours, $this->theirMember]))->assertNotFound();

        expect($this->theirMember->fresh()?->role)->toBe(HouseholdRole::Helper);
    });

    it('cannot reach our own member through their household URL', function (): void {
        $ourMember = $this->ours->memberFor($this->me);

        $this->get(route('households.members.edit', [$this->theirs, $ourMember]))->assertNotFound();
    });
});

it('still lets us reach our own household\'s pages and documents', function (): void {
    $this->get(route('households.show', $this->ours))->assertOk();
    $this->get(route('households.documents.create', $this->ours))->assertOk();
    $this->get(route('households.documents.download', [$this->ours, $this->ourDocument]))->assertOk();
    $this->get(route('households.documents.show', [$this->ours, $this->ourDocument]))->assertOk();
    $this->get(route('households.documents.status', [$this->ours, $this->ourDocument]))->assertOk();
    $this->get(route('households.obligations.index', $this->ours))->assertOk();
    $this->get(route('households.activity.index', $this->ours))->assertOk();
    $this->get(route('households.members.edit', [$this->ours, $this->ours->memberFor($this->me)]))->assertOk();
});

/**
 * One request per household route, as an outsider sends it:
 * label => [route name, HTTP method, URI]. The URI is a closure, so Pest
 * builds it after beforeEach, with this test's households. A route with a
 * record in it is tried twice: under their household, and with their record
 * under our household.
 *
 * @return array<string, array{string, string, Closure(): string}>
 */
function outsiderRequests(): array
{
    $theirObligation = fn (): Obligation => Obligation::factory()->for(test()->theirs)->create();

    return [
        'their household page' => ['households.show', 'GET', fn (): string => route('households.show', test()->theirs)],
        'inviting into their household' => ['households.invitations.store', 'POST', fn (): string => route('households.invitations.store', test()->theirs)],
        'their member\'s settings' => ['households.members.edit', 'GET', fn (): string => route('households.members.edit', [test()->theirs, test()->theirMember])],
        'their member\'s settings under ours' => ['households.members.edit', 'GET', fn (): string => route('households.members.edit', [test()->ours, test()->theirMember])],
        'changing their member' => ['households.members.update', 'PATCH', fn (): string => route('households.members.update', [test()->theirs, test()->theirMember])],
        'changing their member under ours' => ['households.members.update', 'PATCH', fn (): string => route('households.members.update', [test()->ours, test()->theirMember])],
        'the removal page for their member' => ['households.members.remove', 'GET', fn (): string => route('households.members.remove', [test()->theirs, test()->theirMember])],
        'the removal page for their member under ours' => ['households.members.remove', 'GET', fn (): string => route('households.members.remove', [test()->ours, test()->theirMember])],
        'removing their member' => ['households.members.destroy', 'DELETE', fn (): string => route('households.members.destroy', [test()->theirs, test()->theirMember])],
        'removing their member under ours' => ['households.members.destroy', 'DELETE', fn (): string => route('households.members.destroy', [test()->ours, test()->theirMember])],
        'their upload form' => ['households.documents.create', 'GET', fn (): string => route('households.documents.create', test()->theirs)],
        'uploading into their household' => ['households.documents.store', 'POST', fn (): string => route('households.documents.store', test()->theirs)],
        'their letter' => ['households.documents.show', 'GET', fn (): string => route('households.documents.show', [test()->theirs, test()->theirDocument])],
        'their letter under ours' => ['households.documents.show', 'GET', fn (): string => route('households.documents.show', [test()->ours, test()->theirDocument])],
        'their letter\'s status' => ['households.documents.status', 'GET', fn (): string => route('households.documents.status', [test()->theirs, test()->theirDocument])],
        'their letter\'s status under ours' => ['households.documents.status', 'GET', fn (): string => route('households.documents.status', [test()->ours, test()->theirDocument])],
        'downloading their letter' => ['households.documents.download', 'GET', fn (): string => route('households.documents.download', [test()->theirs, test()->theirDocument])],
        'downloading their letter under ours' => ['households.documents.download', 'GET', fn (): string => route('households.documents.download', [test()->ours, test()->theirDocument])],
        'retrying their letter' => ['households.documents.retry', 'POST', fn (): string => route('households.documents.retry', [test()->theirs, test()->theirDocument])],
        'retrying their letter under ours' => ['households.documents.retry', 'POST', fn (): string => route('households.documents.retry', [test()->ours, test()->theirDocument])],
        'reviewing their letter' => ['households.documents.review', 'GET', fn (): string => route('households.documents.review', [test()->theirs, test()->theirDocument])],
        'reviewing their letter under ours' => ['households.documents.review', 'GET', fn (): string => route('households.documents.review', [test()->ours, test()->theirDocument])],
        'confirming their letter' => ['households.documents.confirm', 'POST', fn (): string => route('households.documents.confirm', [test()->theirs, test()->theirDocument])],
        'confirming their letter under ours' => ['households.documents.confirm', 'POST', fn (): string => route('households.documents.confirm', [test()->ours, test()->theirDocument])],
        'the reopen page of their letter' => ['households.documents.reopen', 'GET', fn (): string => route('households.documents.reopen', [test()->theirs, test()->theirDocument])],
        'the reopen page of their letter under ours' => ['households.documents.reopen', 'GET', fn (): string => route('households.documents.reopen', [test()->ours, test()->theirDocument])],
        'reopening their letter' => ['households.documents.reopen.store', 'POST', fn (): string => route('households.documents.reopen.store', [test()->theirs, test()->theirDocument])],
        'reopening their letter under ours' => ['households.documents.reopen.store', 'POST', fn (): string => route('households.documents.reopen.store', [test()->ours, test()->theirDocument])],
        'their deadlines' => ['households.obligations.index', 'GET', fn (): string => route('households.obligations.index', test()->theirs)],
        'marking their deadline done' => ['households.obligations.done', 'POST', fn (): string => route('households.obligations.done', [test()->theirs, $theirObligation()])],
        'marking their deadline done under ours' => ['households.obligations.done', 'POST', fn (): string => route('households.obligations.done', [test()->ours, $theirObligation()])],
        'dismissing their deadline' => ['households.obligations.dismiss', 'POST', fn (): string => route('households.obligations.dismiss', [test()->theirs, $theirObligation()])],
        'dismissing their deadline under ours' => ['households.obligations.dismiss', 'POST', fn (): string => route('households.obligations.dismiss', [test()->ours, $theirObligation()])],
        'their activity' => ['households.activity.index', 'GET', fn (): string => route('households.activity.index', test()->theirs)],
        'API: their deadlines' => ['api.households.obligations.index', 'GET', fn (): string => route('api.households.obligations.index', test()->theirs)],
        'API: their deadline' => ['api.households.obligations.show', 'GET', fn (): string => route('api.households.obligations.show', [test()->theirs, $theirObligation()])],
        'API: their deadline under ours' => ['api.households.obligations.show', 'GET', fn (): string => route('api.households.obligations.show', [test()->ours, $theirObligation()])],
        'API: marking their deadline done' => ['api.households.obligations.done', 'POST', fn (): string => route('api.households.obligations.done', [test()->theirs, $theirObligation()])],
        'API: marking their deadline done under ours' => ['api.households.obligations.done', 'POST', fn (): string => route('api.households.obligations.done', [test()->ours, $theirObligation()])],
        'API: dismissing their deadline' => ['api.households.obligations.dismiss', 'POST', fn (): string => route('api.households.obligations.dismiss', [test()->theirs, $theirObligation()])],
        'API: dismissing their deadline under ours' => ['api.households.obligations.dismiss', 'POST', fn (): string => route('api.households.obligations.dismiss', [test()->ours, $theirObligation()])],
        'API: their letter\'s status' => ['api.households.documents.show', 'GET', fn (): string => route('api.households.documents.show', [test()->theirs, test()->theirDocument])],
        'API: their letter\'s status under ours' => ['api.households.documents.show', 'GET', fn (): string => route('api.households.documents.show', [test()->ours, test()->theirDocument])],
    ];
}

it('answers 404 to an outsider', function (string $routeName, string $method, string $uri): void {
    $response = str_starts_with($routeName, 'api.')
        ? $this->withToken($this->me->createToken('test', ['obligations:read', 'obligations:write'], now()->addDay())->plainTextToken)->json($method, $uri)
        : $this->call($method, $uri);

    $response->assertNotFound();
})->with(outsiderRequests());

it('has an outsider request for every route that takes a household', function (): void {
    $householdRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => in_array('household', $route->parameterNames(), true))
        ->map(fn (Route $route): ?string => $route->getName())
        ->unique()->sort()->values()->all();
    $covered = collect(outsiderRequests())->map(fn (array $request): string => $request[0])->unique()->sort()->values()->all();

    // If this fails, a new household route was added: add an outsider request for it to outsiderRequests().
    expect(array_values(array_diff($householdRoutes, $covered)))->toBe([])
        ->and(array_values(array_diff($covered, $householdRoutes)))->toBe([]);
});

it('uses UUIDs, so household and document IDs cannot be guessed by counting', function (): void {
    expect(Str::isUuid($this->theirs->id))->toBeTrue()
        ->and(Str::isUuid($this->theirDocument->id))->toBeTrue();
});
