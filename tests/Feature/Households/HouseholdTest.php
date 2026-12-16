<?php

declare(strict_types=1);

use App\Models\Household;
use App\Models\User;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

it('offers to create a household when the user has none', function (): void {
    $this->actingAs(User::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertSee(route('households.create'));
});

it('sends a member straight to their household from the dashboard', function (): void {
    [$household, $user] = householdWith(HouseholdRole::Member);

    $this->actingAs($user)->get('/dashboard')->assertRedirect(route('households.show', $household));
});

it('creates a household with the creator as its first Helper', function (): void {
    $user = User::factory()->create(['locale' => Language::Spanish]);

    $response = $this->actingAs($user)->post('/households', [
        'name' => 'Test Household',
        'timezone' => 'America/Chicago',
    ]);

    $household = Household::sole();
    $response->assertRedirect(route('households.show', $household));

    $member = $household->memberFor($user);

    expect($household->name)->toBe('Test Household')
        ->and($household->timezone)->toBe('America/Chicago')
        ->and($household->ai_processing_enabled)->toBeFalse()
        ->and($member?->role)->toBe(HouseholdRole::Helper)
        ->and($member?->language)->toBe(Language::Spanish)
        ->and($member?->timezone)->toBe('America/Chicago');
});

it('rejects a time zone that does not exist', function (): void {
    $this->actingAs(User::factory()->create())
        ->post('/households', ['name' => 'Test Household', 'timezone' => 'Mars/Olympus_Mons'])
        ->assertSessionHasErrors('timezone');

    expect(Household::count())->toBe(0);
});

it('does not let someone who already has a household create another', function (): void {
    [, $user] = householdWith();

    $this->actingAs($user)->get('/households/create')->assertForbidden();
    $this->actingAs($user)
        ->post('/households', ['name' => 'Second Household', 'timezone' => 'UTC'])
        ->assertForbidden();

    expect(Household::count())->toBe(1);
});

it('answers a create request that loses a race like the normal check, not with a server error', function (): void {
    $user = User::factory()->create();
    $other = Household::factory()->create();

    // Simulates a second request finishing first: after the route's check, but
    // before this request adds its member row, the user joins another household.
    Household::created(function () use ($user, $other): void {
        $other->members()->create([
            'user_id' => $user->id,
            'role' => HouseholdRole::Member,
            'language' => Language::English,
            'timezone' => 'UTC',
        ]);
    });

    $this->actingAs($user)
        ->post('/households', ['name' => 'Second Household', 'timezone' => 'UTC'])
        ->assertForbidden()
        ->assertSee(__('You already belong to a household.'));

    expect(Household::count())->toBe(1);
});

it('shows Helpers the invite form and edit links', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $member = addToHousehold($household);

    $this->actingAs($helper)
        ->get(route('households.show', $household))
        ->assertOk()
        ->assertSee($member->name)
        ->assertSee(__('Send invitation'))
        ->assertSee(route('households.members.edit', [$household, $household->memberFor($member)]));
});

it('names the member in each edit link, for screen readers', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $users = [$helper, addToHousehold($household), addToHousehold($household)];

    $response = $this->actingAs($helper)->get(route('households.show', $household))->assertOk();

    foreach ($users as $user) {
        $response->assertSee(
            '<a href="'.route('households.members.edit', [$household, $household->memberFor($user)]).'">Edit<span class="visually-hidden"> '.e($user->name).'</span></a>',
            escape: false,
        );
    }
});

it('hides the invite form and edit links from Members', function (): void {
    [$household, $member] = householdWith(HouseholdRole::Member);

    $this->actingAs($member)
        ->get(route('households.show', $household))
        ->assertOk()
        ->assertDontSee(__('Send invitation'))
        ->assertDontSee('/edit');
});
