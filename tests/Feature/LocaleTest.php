<?php

declare(strict_types=1);

use App\Models\User;
use Letterbridge\Domain\Language;

it('shows pages in the signed-in user\'s language', function (Language $language): void {
    $this->actingAs(User::factory()->create(['locale' => $language]))
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('<html lang="'.$language->value.'">', escape: false);
})->with(Language::cases());

it('uses the default language for guests', function (): void {
    $this->get('/login')->assertSee('<html lang="en">', escape: false);
});
