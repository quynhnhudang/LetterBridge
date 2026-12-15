<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\URL;

it('keeps unverified users out of the app until they confirm their email', function (): void {
    $this->actingAs(User::factory()->unverified()->create())
        ->get('/dashboard')
        ->assertRedirect('/email/verify');
});

it('verifies an email address from the signed link', function (): void {
    $user = User::factory()->unverified()->create();

    $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($link)->assertRedirect('/dashboard?verified=1');

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue();
});

it('rejects a verification link whose signature was changed', function (): void {
    $user = User::factory()->unverified()->create();

    $link = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($link.'tampered')->assertForbidden();

    expect($user->fresh()?->hasVerifiedEmail())->toBeFalse();
});
