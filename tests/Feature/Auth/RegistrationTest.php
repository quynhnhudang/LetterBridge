<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Letterbridge\Domain\Language;

it('shows every supported language on the registration form', function (): void {
    $this->get('/register')
        ->assertOk()
        ->assertSee('English')
        ->assertSee('Tiếng Việt')
        ->assertSee('Español');
});

it('registers a user with their chosen language and asks them to verify their email', function (): void {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Test Person',
        'email' => 'Test.Person@Example.test',
        'locale' => 'vi',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ])->assertRedirect('/dashboard');

    $user = User::sole();

    expect($user->email)->toBe('test.person@example.test')
        ->and($user->locale)->toBe(Language::Vietnamese)
        ->and($user->hasVerifiedEmail())->toBeFalse();

    Notification::assertSentTo($user, VerifyEmail::class);
});

it('rejects a language Letterbridge does not support', function (): void {
    $this->post('/register', [
        'name' => 'Test Person',
        'email' => 'person@example.test',
        'locale' => 'fr',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ])->assertSessionHasErrors('locale');

    expect(User::count())->toBe(0);
});

it('rejects passwords shorter than 12 characters', function (): void {
    $this->post('/register', [
        'name' => 'Test Person',
        'email' => 'person@example.test',
        'locale' => 'en',
        'password' => 'short-pass',
        'password_confirmation' => 'short-pass',
    ])->assertSessionHasErrors('password');
});

it('rejects an email address that is already registered', function (): void {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->post('/register', [
        'name' => 'Test Person',
        'email' => 'taken@example.test',
        'locale' => 'en',
        'password' => 'correct horse battery',
        'password_confirmation' => 'correct horse battery',
    ])->assertSessionHasErrors('email');
});
