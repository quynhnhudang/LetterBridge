<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Mail\HouseholdInvitationMail;
use App\Models\ActivityLog;
use App\Models\Household;
use App\Models\HouseholdInvitation;
use App\Models\HouseholdMember;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

describe('sending', function (): void {
    beforeEach(fn () => Mail::fake());

    it('lets a Helper invite someone and emails them in their language', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => 'New.Person@Example.test',
                'role' => 'member',
                'language' => 'vi',
                'timezone' => 'America/Los_Angeles',
            ])
            ->assertRedirect(route('households.show', $household));

        $invitation = HouseholdInvitation::sole();

        expect($invitation->email)->toBe('new.person@example.test')
            ->and($invitation->role)->toBe(HouseholdRole::Member)
            ->and($invitation->language)->toBe(Language::Vietnamese)
            ->and($invitation->invited_by)->toBe($helper->id)
            ->and($invitation->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)))->toBeTrue();

        Mail::assertQueued(HouseholdInvitationMail::class, fn (HouseholdInvitationMail $mail): bool => $mail->hasTo('new.person@example.test') && $mail->locale === 'vi');
        Mail::assertNothingSent();
    });

    it('does not let a Member invite anyone', function (): void {
        [$household, $member] = householdWith(HouseholdRole::Member);

        $this->actingAs($member)
            ->post(route('households.invitations.store', $household), [
                'email' => 'someone@example.test',
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertForbidden();

        expect(HouseholdInvitation::count())->toBe(0);
        Mail::assertNothingOutgoing();
    });

    it('refuses to invite someone already in the household', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        $existing = addToHousehold($household);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => strtoupper($existing->email),
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertSessionHasErrors('email');
    });

    it('refuses a second invitation while the first is still valid', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        HouseholdInvitation::factory()->for($household)->create(['email' => 'twice@example.test']);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => 'twice@example.test',
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertSessionHasErrors('email');
    });

    it('allows a new invitation once the old one has expired', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        HouseholdInvitation::factory()->for($household)->expired()->create(['email' => 'again@example.test']);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => 'again@example.test',
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertSessionHasNoErrors();

        expect(HouseholdInvitation::count())->toBe(2);
    });

    it('validates role, language and time zone', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => 'not-an-email',
                'role' => 'owner',
                'language' => 'fr',
                'timezone' => 'Nowhere/Special',
            ])
            ->assertSessionHasErrors(['email', 'role', 'language', 'timezone']);
    });

    it('limits how many invitations one person can send in an hour', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);

        foreach (range(1, 20) as $i) {
            $this->actingAs($helper)->post(route('households.invitations.store', $household), [
                'email' => "person{$i}@example.test",
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])->assertRedirect();
        }

        $this->actingAs($helper)->post(route('households.invitations.store', $household), [
            'email' => 'one-too-many@example.test',
            'role' => 'member',
            'language' => 'en',
            'timezone' => 'UTC',
        ])->assertTooManyRequests();
    });

    it('allows a new invitation when the email for the old one could not be sent', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        HouseholdInvitation::factory()->for($household)->create(['email' => 'bounced@example.test', 'email_failed_at' => now()]);

        $this->actingAs($helper)
            ->post(route('households.invitations.store', $household), [
                'email' => 'bounced@example.test',
                'role' => 'member',
                'language' => 'en',
                'timezone' => 'UTC',
            ])
            ->assertSessionHasNoErrors();

        expect(HouseholdInvitation::count())->toBe(2);
        Mail::assertQueued(HouseholdInvitationMail::class);
    });

    it('marks the invitation when its email fails for good, and logs no address', function (): void {
        $invitation = HouseholdInvitation::factory()->create(['email' => 'unreachable@example.test']);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.' '.json_encode($event->context);
        });

        (new HouseholdInvitationMail($invitation))->failed(new RuntimeException('Connection refused by unreachable@example.test'));

        expect($invitation->refresh()->email_failed_at)->not->toBeNull()
            ->and($logged)->toHaveCount(1)
            ->and($logged[0])->toContain('Sending an invitation email failed.')
            ->and($logged[0])->toContain($invitation->id)
            ->and($logged[0])->not->toContain('unreachable@example.test');
    });

    it('tells the Helper when an invitation email could not be sent', function (): void {
        [$household, $helper] = householdWith(HouseholdRole::Helper);
        HouseholdInvitation::factory()->for($household)->create(['email' => 'bounced@example.test', 'email_failed_at' => now()]);
        HouseholdInvitation::factory()->for($household)->create(['email' => 'fine@example.test']);

        $this->actingAs($helper)->get(route('households.show', $household))->assertOk()
            ->assertSeeInOrder(['bounced@example.test', 'Email couldn&#039;t be sent. Check the address and invite them again.', 'fine@example.test', 'expires'], false);
    });

    it('is retried from the queue: three tries, waiting longer each time', function (): void {
        $mail = new HouseholdInvitationMail(HouseholdInvitation::factory()->create());
        $job = new SendQueuedMailable($mail);

        expect($mail)->toBeInstanceOf(ShouldQueue::class)
            ->and($job->tries)->toBe(3)
            ->and($job->backoff())->toBe([60, 300]);
    });

    it('puts the signed link and household name in the email', function (): void {
        $invitation = HouseholdInvitation::factory()->create();

        $html = (new HouseholdInvitationMail($invitation))->render();

        expect($html)->toContain(e($invitation->household->name))
            ->toContain(e($invitation->signedUrl()));
    });
});

describe('opening the link', function (): void {
    it('rejects a link without a valid signature', function (): void {
        $invitation = HouseholdInvitation::factory()->create();

        $this->get(route('invitations.show', $invitation))->assertForbidden();
        $this->get($invitation->signedUrl().'0')->assertForbidden();
    });

    it('rejects a link after it expires', function (): void {
        $invitation = HouseholdInvitation::factory()->create();
        $url = $invitation->signedUrl();

        $this->travel(HouseholdInvitation::VALID_FOR_DAYS + 1)->days();

        $this->get($url)->assertForbidden();
    });

    it('shows a guest the invitation and remembers the link for after login', function (): void {
        $invitation = HouseholdInvitation::factory()->create();
        $url = $invitation->signedUrl();

        $this->get($url)
            ->assertOk()
            ->assertSee($invitation->household->name)
            ->assertSee(route('register', ['email' => $invitation->email]), escape: false)
            ->assertSessionHas('url.intended', $url);
    });

    it('says when an invitation has already been used', function (): void {
        $invitation = HouseholdInvitation::factory()->accepted()->create();

        $this->get($invitation->signedUrl())->assertStatus(410);
    });

    it('tells a user signed in with a different email that the invitation is not theirs', function (): void {
        $invitation = HouseholdInvitation::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get($invitation->signedUrl())
            ->assertForbidden();
    });
});

describe('accepting', function (): void {
    it('adds the invited person with the role, language and time zone the Helper chose', function (): void {
        $user = User::factory()->create(['email' => 'invitee@example.test']);
        $invitation = HouseholdInvitation::factory()->create([
            'email' => 'invitee@example.test',
            'role' => HouseholdRole::Helper,
            'language' => Language::Spanish,
            'timezone' => 'America/Denver',
        ]);

        $this->actingAs($user)
            ->post($invitation->signedUrl())
            ->assertRedirect(route('households.show', $invitation->household_id));

        $member = $invitation->household->memberFor($user);

        expect($member?->role)->toBe(HouseholdRole::Helper)
            ->and($member?->language)->toBe(Language::Spanish)
            ->and($member?->timezone)->toBe('America/Denver')
            ->and($invitation->fresh()?->accepted_at)->not->toBeNull();
    });

    it('works only once', function (): void {
        $user = User::factory()->create(['email' => 'invitee@example.test']);
        $invitation = HouseholdInvitation::factory()->create(['email' => 'invitee@example.test']);
        $url = $invitation->signedUrl();

        $this->actingAs($user)->post($url)->assertRedirect();
        $invitation->household->members()->whereBelongsTo($user)->delete();

        $this->actingAs($user)->post($url)
            ->assertStatus(410)
            ->assertSeeText('This invitation has expired or has already been used.');

        expect($user->membership()->exists())->toBeFalse();
    });

    it('cannot be accepted by a different account', function (): void {
        $invitation = HouseholdInvitation::factory()->create(['email' => 'invitee@example.test']);
        $someoneElse = User::factory()->create(['email' => 'other@example.test']);

        $this->actingAs($someoneElse)->post($invitation->signedUrl())
            ->assertForbidden()
            ->assertSeeText('This invitation was sent to a different email address.');

        expect($someoneElse->membership()->exists())->toBeFalse()
            ->and($invitation->fresh()?->accepted_at)->toBeNull();
    });

    it('requires a verified email address', function (): void {
        $user = User::factory()->unverified()->create(['email' => 'invitee@example.test']);
        $invitation = HouseholdInvitation::factory()->create(['email' => 'invitee@example.test']);

        $this->actingAs($user)->post($invitation->signedUrl())->assertRedirect('/email/verify');

        expect($user->membership()->exists())->toBeFalse();
    });

    it('refuses someone who already belongs to a household', function (): void {
        [, $user] = householdWith(HouseholdRole::Member);
        $invitation = HouseholdInvitation::factory()->create(['email' => $user->email]);

        $this->actingAs($user)->get($invitation->signedUrl())->assertStatus(409);
        $this->actingAs($user)->post($invitation->signedUrl())
            ->assertStatus(409)
            ->assertSeeText('You already belong to a household.');

        expect($invitation->fresh()?->accepted_at)->toBeNull();
    });

    it('answers like the normal check, not with a server error, if the user joins another household at the same moment', function (): void {
        $user = User::factory()->create(['email' => 'invitee@example.test']);
        $invitation = HouseholdInvitation::factory()->create(['email' => 'invitee@example.test']);
        $other = Household::factory()->create();

        // Simulates a second request finishing first: after the "already a member?"
        // check, but before this request's insert, the user joins another household.
        HouseholdMember::creating(function (HouseholdMember $member) use ($user, $other): void {
            if ($member->household_id !== $other->id) {
                $other->members()->create([
                    'user_id' => $user->id,
                    'role' => HouseholdRole::Member,
                    'language' => Language::English,
                    'timezone' => 'UTC',
                ]);
            }
        });

        $this->actingAs($user)->post($invitation->signedUrl())
            ->assertStatus(409)
            ->assertSeeText('You already belong to a household.');

        expect($invitation->fresh()?->accepted_at)->toBeNull()
            ->and($invitation->household->hasMember($user))->toBeFalse()
            ->and(ActivityLog::where('action', ActivityAction::MemberJoined)->exists())->toBeFalse();
    });
});
