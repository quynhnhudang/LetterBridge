<?php

declare(strict_types=1);

use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

it('lets an open deadline become done or dismissed, and nothing else', function (ObligationStatus $from, ObligationStatus $to, bool $allowed): void {
    expect($from->canTransitionTo($to))->toBe($allowed);
})->with([
    'done' => [ObligationStatus::Open, ObligationStatus::Done, true],
    'dismissed' => [ObligationStatus::Open, ObligationStatus::Dismissed, true],
    'open again' => [ObligationStatus::Open, ObligationStatus::Open, false],
    'reopen a done one' => [ObligationStatus::Done, ObligationStatus::Open, false],
    'dismiss a done one' => [ObligationStatus::Done, ObligationStatus::Dismissed, false],
    'reopen a dismissed one' => [ObligationStatus::Dismissed, ObligationStatus::Open, false],
]);

it('lets any member mark a deadline done, but only Helpers dismiss one, review letters or reopen them (D7)', function (): void {
    expect(HouseholdRole::Member->canMarkObligationsDone())->toBeTrue()
        ->and(HouseholdRole::Helper->canMarkObligationsDone())->toBeTrue()
        ->and(HouseholdRole::Member->canDismissObligations())->toBeFalse()
        ->and(HouseholdRole::Helper->canDismissObligations())->toBeTrue()
        ->and(HouseholdRole::Member->canReopenLetters())->toBeFalse()
        ->and(HouseholdRole::Helper->canReopenLetters())->toBeTrue()
        ->and(HouseholdRole::Member->canReviewLetters())->toBeFalse()
        ->and(HouseholdRole::Helper->canReviewLetters())->toBeTrue();
});
