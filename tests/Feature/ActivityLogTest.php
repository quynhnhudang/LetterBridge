<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Activity\ActivityLogIsAppendOnly;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Letterbridge\Domain\Household\HouseholdRole;

function logEntry(ActivityAction $action): ActivityLog
{
    return ActivityLog::query()->where('action', $action)->sole();
}

describe('append-only', function (): void {
    beforeEach(function (): void {
        $this->entry = ActivityLog::create([
            'household_id' => '0193f1c2-0000-7000-8000-000000000001',
            'actor_id' => null,
            'action' => ActivityAction::HouseholdCreated,
            'subject_type' => 'Household',
            'subject_id' => '0193f1c2-0000-7000-8000-000000000001',
        ]);
    });

    it('refuses to change a saved entry', function (): void {
        $this->entry->subject_id = 'something-else';
        $this->entry->save();
    })->throws(ActivityLogIsAppendOnly::class);

    it('refuses to delete an entry', function (): void {
        $this->entry->delete();
    })->throws(ActivityLogIsAppendOnly::class);

    it('refuses bulk updates', function (): void {
        ActivityLog::query()->where('id', $this->entry->id)->update(['subject_id' => 'x']);
    })->throws(ActivityLogIsAppendOnly::class);

    it('refuses bulk deletes', function (): void {
        ActivityLog::query()->delete();
    })->throws(ActivityLogIsAppendOnly::class);

    it('refuses to empty the log', function (): void {
        ActivityLog::truncate();
    })->throws(ActivityLogIsAppendOnly::class);

    it('refuses a raw update in the database itself', function (): void {
        expect(fn () => DB::table('activity_log')->where('id', $this->entry->id)->update(['subject_id' => 'x']))
            ->toThrow(QueryException::class, 'append-only');

        expect(DB::table('activity_log')->where('id', $this->entry->id)->value('subject_id'))
            ->toBe('0193f1c2-0000-7000-8000-000000000001');
    });

    it('refuses a raw delete in the database itself', function (): void {
        expect(fn () => DB::table('activity_log')->where('id', $this->entry->id)->delete())
            ->toThrow(QueryException::class, 'append-only');

        expect(DB::table('activity_log')->where('id', $this->entry->id)->exists())->toBeTrue();
    });

    it('also refuses a raw update that bypasses the model\'s query builder', function (): void {
        expect(fn () => ActivityLog::query()->toBase()->update(['subject_id' => 'x']))
            ->toThrow(QueryException::class, 'append-only');
    });

    it('leaves the entry unchanged after a refused update', function (): void {
        try {
            $this->entry->update(['subject_id' => 'x']);
        } catch (ActivityLogIsAppendOnly) {
        }

        expect(ActivityLog::query()->find($this->entry->id)?->subject_id)
            ->toBe('0193f1c2-0000-7000-8000-000000000001');
    });

    it('records when an entry was created and has no updated_at', function (): void {
        expect($this->entry->fresh()?->created_at)->not->toBeNull()
            ->and(Schema::hasColumn('activity_log', 'updated_at'))->toBeFalse();
    });
});

describe('what gets logged', function (): void {
    it('logs household creation', function (): void {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/households', ['name' => 'Test Household', 'timezone' => 'UTC']);

        $entry = logEntry(ActivityAction::HouseholdCreated);

        expect($entry->household_id)->toBe(Household::sole()->id)
            ->and($entry->actor_id)->toBe($user->id)
            ->and($entry->ip)->toBe('127.0.0.1');
    });

    it('logs invitations without the invitee\'s email address', function (): void {
        Mail::fake();
        [$household, $helper] = householdWith(HouseholdRole::Helper);

        $this->actingAs($helper)->post(route('households.invitations.store', $household), [
            'email' => 'private.person@example.test',
            'role' => 'member',
            'language' => 'es',
            'timezone' => 'UTC',
        ]);

        $entry = logEntry(ActivityAction::MemberInvited);

        expect($entry->subject_id)->toBe(HouseholdInvitation::sole()->id)
            ->and($entry->metadata)->toEqual(['role' => 'member'])
            ->and(json_encode($entry->getAttributes()))->not->toContain('private.person');
    });

    it('logs a person joining, with the joining user as the actor', function (): void {
        $user = User::factory()->create(['email' => 'joiner@example.test']);
        $invitation = HouseholdInvitation::factory()->create(['email' => 'joiner@example.test']);

        $this->actingAs($user)->post($invitation->signedUrl());

        $entry = logEntry(ActivityAction::MemberJoined);

        expect($entry->household_id)->toBe($invitation->household_id)
            ->and($entry->actor_id)->toBe($user->id)
            ->and($entry->metadata)->toEqual(['role' => 'member', 'invitation_id' => $invitation->id]);
    });

    it('logs role and settings changes', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $member = $household->memberFor(addToHousehold($household));

        $this->actingAs($helper)->patch(route('households.members.update', [$household, $member]), [
            'role' => 'helper', 'language' => 'vi', 'timezone' => 'Asia/Ho_Chi_Minh',
        ]);

        expect(logEntry(ActivityAction::MemberUpdated)->metadata)
            ->toEqual(['role' => 'helper', 'language' => 'vi', 'timezone' => 'Asia/Ho_Chi_Minh', 'reminders_enabled' => true]);
    });

    it('logs removals', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $removed = addToHousehold($household);
        $member = $household->memberFor($removed);

        $this->actingAs($helper)->delete(route('households.members.destroy', [$household, $member]));

        $entry = logEntry(ActivityAction::MemberRemoved);

        expect($entry->subject_id)->toBe((string) $member?->id)
            ->and($entry->metadata)->toEqual(['user_id' => $removed->id, 'role' => 'member']);
    });

    it('does not log a change that a business rule refused', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);

        $this->actingAs($helper)->delete(route('households.members.destroy', [$household, $household->memberFor($helper)]));

        expect(ActivityLog::query()->where('action', ActivityAction::MemberRemoved)->exists())->toBeFalse();
    });

    it('logs uploads with type and size but never the file name', function (): void {
        Queue::fake();
        [$household, $user] = householdWith();

        $this->actingAs($user)->post(route('households.documents.store', $household), [
            'document' => UploadedFile::fake()->createWithContent('Confidential medical letter.pdf', (string) file_get_contents(fixture('sample-letter.pdf'))),
        ]);

        $entry = logEntry(ActivityAction::DocumentUploaded);
        $document = Document::sole();

        expect($entry->subject_id)->toBe($document->id)
            ->and($entry->metadata)->toEqual(['mime' => 'application/pdf', 'size_bytes' => $document->size_bytes])
            ->and(json_encode($entry->getAttributes()))->not->toContain('Confidential');
    });

    it('logs downloads', function (): void {
        [$household, $user] = householdWith();
        $document = Document::factory()->for($household)->create();

        $this->actingAs($user)->get(route('households.documents.download', [$household, $document]))->assertOk();

        $entry = logEntry(ActivityAction::DocumentDownloaded);

        expect($entry->subject_id)->toBe($document->id)
            ->and($entry->actor_id)->toBe($user->id);
    });

    it('does not log a download that was refused', function (): void {
        [$household] = householdWith();
        $document = Document::factory()->for($household)->create();
        [, $outsider] = householdWith();

        $this->actingAs($outsider)->get(route('households.documents.download', [$household, $document]))->assertNotFound();

        expect(ActivityLog::query()->where('action', ActivityAction::DocumentDownloaded)->exists())->toBeFalse();
    });
});
