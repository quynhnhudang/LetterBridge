<?php

declare(strict_types=1);

use App\Models\HouseholdMember;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

it('lets a Helper change a member\'s role, language and time zone', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $member = $household->memberFor(addToHousehold($household));

    $this->actingAs($helper)
        ->patch(route('households.members.update', [$household, $member]), [
            'role' => 'helper',
            'language' => 'vi',
            'timezone' => 'Asia/Ho_Chi_Minh',
        ])
        ->assertRedirect(route('households.show', $household));

    $member = $member?->fresh();

    expect($member?->role)->toBe(HouseholdRole::Helper)
        ->and($member?->language)->toBe(Language::Vietnamese)
        ->and($member?->timezone)->toBe('Asia/Ho_Chi_Minh');
});

it('does not let the last Helper become a Member', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $self = $household->memberFor($helper);

    $this->actingAs($helper)
        ->from(route('households.members.edit', [$household, $self]))
        ->patch(route('households.members.update', [$household, $self]), [
            'role' => 'member',
            'language' => 'en',
            'timezone' => 'UTC',
        ])
        ->assertSessionHasErrors('role');

    expect($self?->fresh()?->role)->toBe(HouseholdRole::Helper)
        ->and($self?->fresh()?->timezone)->toBe('America/New_York');
});

it('lets a Helper step down when another Helper remains', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    addToHousehold($household, HouseholdRole::Helper);
    $self = $household->memberFor($helper);

    $this->actingAs($helper)
        ->patch(route('households.members.update', [$household, $self]), [
            'role' => 'member',
            'language' => 'en',
            'timezone' => 'UTC',
        ])
        ->assertSessionHasNoErrors();

    expect($self?->fresh()?->role)->toBe(HouseholdRole::Member);
});

it('asks a Helper to confirm before removing a member', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $member = $household->memberFor(addToHousehold($household));
    assert($member instanceof HouseholdMember);

    $this->actingAs($helper)
        ->get(route('households.members.edit', [$household, $member]))
        ->assertOk()
        ->assertSee(route('households.members.remove', [$household, $member]))
        ->assertDontSee('value="DELETE"', escape: false);

    $this->actingAs($helper)
        ->get(route('households.members.remove', [$household, $member]))
        ->assertOk()
        ->assertSeeText('Remove '.$member->user->name.' from the household?')
        ->assertSee('action="'.route('households.members.destroy', [$household, $member]).'"', escape: false)
        ->assertSee(route('households.members.edit', [$household, $member]));

    expect($household->hasMember($member->user))->toBeTrue();
});

it('lets a Helper remove a Member', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);
    $user = addToHousehold($household);

    $this->actingAs($helper)
        ->delete(route('households.members.destroy', [$household, $household->memberFor($user)]))
        ->assertRedirect(route('dashboard'));

    expect($household->hasMember($user))->toBeFalse();
});

it('does not let the last Helper remove themselves', function (): void {
    [$household, $helper] = householdWith(HouseholdRole::Helper);

    $this->actingAs($helper)
        ->delete(route('households.members.destroy', [$household, $household->memberFor($helper)]))
        ->assertSessionHasErrors('member');

    expect($household->hasMember($helper))->toBeTrue();
});

it('does not let a Member manage anyone', function (): void {
    [$household, $member] = householdWith(HouseholdRole::Member);
    $other = $household->memberFor(addToHousehold($household));
    assert($other instanceof HouseholdMember);

    $this->actingAs($member)->get(route('households.members.edit', [$household, $other]))->assertForbidden();
    $this->actingAs($member)->get(route('households.members.remove', [$household, $other]))->assertForbidden();
    $this->actingAs($member)
        ->patch(route('households.members.update', [$household, $other]), [
            'role' => 'helper', 'language' => 'en', 'timezone' => 'UTC',
        ])
        ->assertForbidden();
    $this->actingAs($member)->delete(route('households.members.destroy', [$household, $other]))->assertForbidden();

    expect($other->fresh()?->role)->toBe(HouseholdRole::Member);
});
