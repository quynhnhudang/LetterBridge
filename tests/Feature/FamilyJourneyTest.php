<?php

declare(strict_types=1);

use App\Mail\HouseholdInvitationMail;
use App\Models\Document;
use App\Models\Household;
use App\Models\User;
use App\Vault\DecryptionFailed;
use App\Vault\SodiumDocumentVault;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/*
 * The Phase 1 "done when" journey in one test, using the same links a real
 * person would get by email: register, verify, create a household, invite a
 * second person, they register and join, upload a PDF, download it again.
 */

function verificationLinkFor(User $user): string
{
    $link = null;

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $notification) use ($user, &$link): bool {
        $link = $notification->toMail($user)->actionUrl;

        return true;
    });

    return (string) $link;
}

it('takes a family from sign-up to a downloaded, encrypted letter', function (): void {
    Notification::fake();
    Mail::fake();

    // 1. The Helper registers and confirms their email address.
    $this->post('/register', [
        'name' => 'Test Helper',
        'email' => 'helper@example.test',
        'locale' => 'en',
        'password' => 'a long test passphrase',
        'password_confirmation' => 'a long test passphrase',
    ])->assertRedirect('/dashboard');

    $helper = User::query()->where('email', 'helper@example.test')->sole();
    $this->get(verificationLinkFor($helper))->assertRedirect('/dashboard?verified=1');

    // 2. They create a household.
    $this->post('/households', ['name' => 'Test Household', 'timezone' => 'America/New_York']);
    $household = Household::sole();

    // 3. They invite a parent, who reads Vietnamese.
    $this->post(route('households.invitations.store', $household), [
        'email' => 'parent@example.test',
        'role' => 'member',
        'language' => 'vi',
        'timezone' => 'America/New_York',
    ])->assertRedirect(route('households.show', $household));

    $invitationLink = null;
    Mail::assertQueued(HouseholdInvitationMail::class, function (HouseholdInvitationMail $mail) use (&$invitationLink): bool {
        $invitationLink = $mail->invitation->signedUrl();

        return $mail->hasTo('parent@example.test');
    });

    $this->post('/logout');

    // 4. The parent opens the link, registers, verifies and is brought back to join.
    $this->get((string) $invitationLink)->assertOk();

    $this->post('/register', [
        'name' => 'Test Parent',
        'email' => 'parent@example.test',
        'locale' => 'vi',
        'password' => 'another long passphrase',
        'password_confirmation' => 'another long passphrase',
    ])->assertRedirect((string) $invitationLink);

    $parent = User::query()->where('email', 'parent@example.test')->sole();
    $this->get((string) $invitationLink)->assertOk()->assertSessionHas('url.intended', $invitationLink);
    $this->get(verificationLinkFor($parent))->assertRedirect((string) $invitationLink);

    $this->post((string) $invitationLink)->assertRedirect(route('households.show', $household));

    expect($household->memberFor($parent)?->role)->toBe(HouseholdRole::Member)
        ->and($household->memberFor($parent)?->language)->toBe(Language::Vietnamese);

    // 5. The parent uploads a PDF from their phone. Tests run queued jobs
    // straight away, so it has been read (with the real pdftotext) by the
    // time the document page opens...
    $original = (string) file_get_contents(fixture('sample-letter.pdf'));
    $response = $this->post(route('households.documents.store', $household), [
        'document' => UploadedFile::fake()->createWithContent('letter.pdf', $original),
    ]);

    $document = Document::sole();
    $response->assertRedirect(route('households.documents.show', [$household, $document]));
    $this->get(route('households.documents.show', [$household, $document]))
        ->assertOk()
        // The parent chose Vietnamese, so the page is in Vietnamese.
        ->assertSee('<html lang="vi">', false)
        ->assertSee(trans_choice('Ready for review. We read 1 page.|Ready for review. We read :count pages.', 1, [], 'vi'));

    // ...and the Helper downloads exactly the same bytes.
    $this->actingAs($helper->refresh())
        ->get(route('households.documents.download', [$household, $document]))
        ->assertOk()
        ->assertStreamedContent($original);

    // 6. On disk, the file is unreadable without the vault key.
    $onDisk = (string) file_get_contents($this->vaultDirectory.'/'.$document->vault_path);

    expect($onDisk)->not->toContain('FICTIONAL TEST LETTER')
        ->and($onDisk)->not->toContain('%PDF')
        ->and(fn () => (new SodiumDocumentVault(random_bytes(32), $this->vaultDirectory))->decrypt($document->vaultEntry(), $document->id))
        ->toThrow(DecryptionFailed::class);
});
