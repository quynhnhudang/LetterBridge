<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ListObligationsRequest;
use App\Models\Household;
use App\Models\Obligation;
use App\Models\User;
use App\Obligations\ChangeObligationStatus;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Letterbridge\Domain\Obligation\ObligationStatus;

final class ObligationController extends Controller
{
    /**
     * The household's deadlines with one status, soonest first; those with
     * no due date come last.
     */
    public function index(ListObligationsRequest $request, Household $household): View
    {
        $status = $request->status();

        $obligations = $household->obligations()
            ->with('counterparty')
            ->where('status', $status)
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->get();

        return view('obligations.index', [
            'household' => $household,
            'obligations' => $obligations,
            'status' => $status,
            'statuses' => ObligationStatus::cases(),
        ]);
    }

    public function done(
        Household $household,
        Obligation $obligation,
        ChangeObligationStatus $changeStatus,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        return $this->afterChange($household, $changeStatus->handle($obligation, ObligationStatus::Done, $user), __('Marked as done.'));
    }

    public function dismiss(
        Household $household,
        Obligation $obligation,
        ChangeObligationStatus $changeStatus,
        #[CurrentUser] User $user,
    ): RedirectResponse {
        return $this->afterChange($household, $changeStatus->handle($obligation, ObligationStatus::Dismissed, $user), __('Dismissed.'));
    }

    private function afterChange(Household $household, bool $changed, string $message): RedirectResponse
    {
        return redirect()->route('households.obligations.index', $household)->with(
            'status',
            $changed ? $message : __('Someone already marked that deadline done or dismissed it.'),
        );
    }
}
