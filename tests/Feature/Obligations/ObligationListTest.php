<?php

declare(strict_types=1);

use App\Activity\ActivityAction;
use App\Models\ActivityLog;
use App\Models\Counterparty;
use App\Models\Household;
use App\Models\Obligation;
use App\Obligations\ChangeObligationStatus;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Obligation\ObligationStatus;

/*
 * The household's deadlines: every member sees them and may mark one done
 * (decision D7); only Helpers may dismiss one.
 */

beforeEach(function (): void {
    [$this->household, $this->helper] = householdWith(HouseholdRole::Helper);
    $this->member = addToHousehold($this->household, HouseholdRole::Member);
});

function obligationFrom(Household $household, string $sender, ?string $dueAt, ObligationStatus $status = ObligationStatus::Open): Obligation
{
    return Obligation::factory()->for($household)->create([
        'counterparty_id' => Counterparty::query()->firstOrCreate(['household_id' => $household->id, 'name' => $sender])->id,
        'due_at' => $dueAt,
        'status' => $status,
    ]);
}

function listUrl(Household $household, ?string $status = null): string
{
    return route('households.obligations.index', $status === null ? [$household] : [$household, 'status' => $status]);
}

describe('the list', function (): void {
    it('shows open deadlines to any member, soonest first, with undated ones last', function (): void {
        obligationFrom($this->household, 'Later Water Co.', '2027-03-01 07:59:59');
        obligationFrom($this->household, 'No Date Clinic', null);
        obligationFrom($this->household, 'Sooner Power Co.', '2027-01-16 07:59:59');
        obligationFrom($this->household, 'Paid Gas Co.', '2027-01-01 07:59:59', ObligationStatus::Done);

        $page = $this->actingAs($this->member)->get(listUrl($this->household))->assertOk()
            ->assertSeeInOrder(['Sooner Power Co.', 'Later Water Co.', 'No Date Clinic'])
            ->assertDontSee('Paid Gas Co.');

        expect((string) $page->getContent())->toMatch('/aria-current="page"\s*>To do</');
    });

    it('shows due dates in the household\'s time zone', function (): void {
        $this->household->update(['timezone' => 'America/Los_Angeles']);
        // The end of January 15 in Los Angeles is already January 16 in UTC.
        obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');

        $this->actingAs($this->member)->get(listUrl($this->household))->assertOk()->assertSee('January 15, 2027');
    });

    it('filters by status', function (): void {
        obligationFrom($this->household, 'Open Co.', '2027-01-16 07:59:59');
        obligationFrom($this->household, 'Done Co.', '2027-01-16 07:59:59', ObligationStatus::Done);
        obligationFrom($this->household, 'Dismissed Co.', '2027-01-16 07:59:59', ObligationStatus::Dismissed);

        $this->actingAs($this->member)->get(listUrl($this->household, 'done'))->assertOk()
            ->assertSee('Done Co.')->assertDontSee('Open Co.')->assertDontSee('Dismissed Co.')
            ->assertDontSee('Mark done');
        $this->get(listUrl($this->household, 'dismissed'))->assertOk()
            ->assertSee('Dismissed Co.')->assertDontSee('Done Co.');
    });

    it('turns away an unknown status filter with a validation error', function (): void {
        $this->actingAs($this->member)->from(route('households.show', $this->household))
            ->get(listUrl($this->household, 'deleted'))
            ->assertRedirect(route('households.show', $this->household))
            ->assertSessionHasErrors('status');
    });

    it('says when there is nothing to do', function (): void {
        $this->actingAs($this->member)->get(listUrl($this->household))->assertOk()->assertSee('Nothing to do right now.');
    });

    it('offers Dismiss only to Helpers', function (): void {
        obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');

        $this->actingAs($this->member)->get(listUrl($this->household))->assertSee('Mark done')->assertDontSee('Dismiss<');
        $this->actingAs($this->helper)->get(listUrl($this->household))->assertSee('Mark done')->assertSee('Dismiss<', false);
    });

    it('is linked from the household page', function (): void {
        $this->actingAs($this->member)->get(route('households.show', $this->household))
            ->assertSee('href="'.listUrl($this->household).'"', false);
    });
});

describe('changing a deadline', function (): void {
    it('lets any member mark it done, and logs who did', function (): void {
        $obligation = obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');

        $this->actingAs($this->member)
            ->post(route('households.obligations.done', [$this->household, $obligation]))
            ->assertRedirect(listUrl($this->household))
            ->assertSessionHas('status', 'Marked as done.');

        $obligation->refresh();
        $entry = ActivityLog::query()->where('action', ActivityAction::ObligationDone)->sole();

        expect($obligation->status)->toBe(ObligationStatus::Done)
            ->and($obligation->status_changed_by)->toBe($this->member->id)
            ->and($obligation->status_changed_at)->not->toBeNull()
            ->and($entry->actor_id)->toBe($this->member->id)
            ->and($entry->subject_id)->toBe($obligation->id);
    });

    it('lets a Helper dismiss it', function (): void {
        $obligation = obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');

        $this->actingAs($this->helper)
            ->post(route('households.obligations.dismiss', [$this->household, $obligation]))
            ->assertSessionHas('status', 'Dismissed.');

        expect($obligation->refresh()->status)->toBe(ObligationStatus::Dismissed)
            ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDismissed)->count())->toBe(1);
    });

    it('refuses a Member who tries to dismiss it', function (): void {
        $obligation = obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');

        $this->actingAs($this->member)
            ->post(route('households.obligations.dismiss', [$this->household, $obligation]))
            ->assertForbidden();

        expect($obligation->refresh()->status)->toBe(ObligationStatus::Open)
            ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDismissed)->count())->toBe(0);
    });

    it('changes nothing when it was already done, and says so', function (): void {
        $obligation = obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59', ObligationStatus::Done);

        $this->actingAs($this->helper)
            ->post(route('households.obligations.dismiss', [$this->household, $obligation]))
            ->assertSessionHas('status', 'Someone already marked that deadline done or dismissed it.');

        expect($obligation->refresh()->status)->toBe(ObligationStatus::Done)
            ->and($obligation->status_changed_by)->toBeNull()
            ->and(ActivityLog::query()->where('action', ActivityAction::ObligationDismissed)->count())->toBe(0);
    });

    it('does not apply a change based on a status someone else has since changed', function (): void {
        $obligation = obligationFrom($this->household, 'Sample Power Co.', '2027-01-16 07:59:59');
        $stale = Obligation::query()->findOrFail($obligation->id);

        // Someone else dismisses it after we loaded it.
        $obligation->forceFill(['status' => ObligationStatus::Dismissed])->save();

        $this->actingAs($this->member);
        $changed = app(ChangeObligationStatus::class)->handle($stale, ObligationStatus::Done, $this->member);

        expect($changed)->toBeFalse()
            ->and($obligation->refresh()->status)->toBe(ObligationStatus::Dismissed);
    });
});
