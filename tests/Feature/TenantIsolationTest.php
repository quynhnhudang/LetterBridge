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

    it('hides the upload form', function (): void {
        $this->get(route('households.documents.create', $this->theirs))->assertNotFound();
    });

    it('hides member edit pages', function (): void {
        $this->get(route('households.members.edit', [$this->theirs, $this->theirMember]))->assertNotFound();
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
    it('cannot open their page or poll their status', function (): void {
        $this->get(route('households.documents.show', [$this->theirs, $this->theirDocument]))->assertNotFound();
        $this->get(route('households.documents.status', [$this->theirs, $this->theirDocument]))->assertNotFound();
    });

    it('cannot open their page or status by putting their ID under our household URL', function (): void {
        $this->get(route('households.documents.show', [$this->ours, $this->theirDocument]))->assertNotFound();
        $this->get(route('households.documents.status', [$this->ours, $this->theirDocument]))->assertNotFound();
    });

    it('cannot download them through their household URL', function (): void {
        $this->get(route('households.documents.download', [$this->theirs, $this->theirDocument]))->assertNotFound();
    });

    it('cannot download them by putting their ID under our household URL', function (): void {
        $this->get(route('households.documents.download', [$this->ours, $this->theirDocument]))->assertNotFound();
    });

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

    it('cannot list them', function (): void {
        $this->get(route('households.obligations.index', $this->theirs))->assertNotFound();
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
    it('cannot be seen', function (): void {
        $this->get(route('households.activity.index', $this->theirs))->assertNotFound();
    });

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

    it('cannot read their letters\' status, through their URL or ours', function (): void {
        $this->withToken($this->token)->getJson(route('api.households.documents.show', [$this->theirs, $this->theirDocument]))->assertNotFound();
        app('auth')->forgetGuards();
        $this->withToken($this->token)->getJson(route('api.households.documents.show', [$this->ours, $this->theirDocument]))->assertNotFound();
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

it('covers every route that takes a household', function (): void {
    $tested = [
        'households.show',
        'households.invitations.store',
        'households.members.edit',
        'households.members.update',
        'households.members.destroy',
        'households.documents.create',
        'households.documents.store',
        'households.documents.download',
        'households.documents.show',
        'households.documents.status',
        'households.documents.retry',
        'households.documents.review',
        'households.documents.confirm',
        'households.documents.reopen',
        'households.documents.reopen.store',
        'households.obligations.index',
        'households.obligations.done',
        'households.obligations.dismiss',
        'households.activity.index',
        'api.households.obligations.index',
        'api.households.obligations.show',
        'api.households.obligations.done',
        'api.households.obligations.dismiss',
        'api.households.documents.show',
    ];

    $householdRoutes = collect(app('router')->getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => in_array('household', $route->parameterNames(), true))
        ->map(fn (Route $route): ?string => $route->getName())
        ->sort()
        ->values()
        ->all();

    // If this fails, a new household route was added: add isolation tests for it above.
    expect($householdRoutes)->toEqual(collect($tested)->sort()->values()->all());
});

it('uses UUIDs, so household and document IDs cannot be guessed by counting', function (): void {
    expect(Str::isUuid($this->theirs->id))->toBeTrue()
        ->and(Str::isUuid($this->theirDocument->id))->toBeTrue();
});
