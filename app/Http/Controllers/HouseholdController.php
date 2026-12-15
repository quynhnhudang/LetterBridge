<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Http\Requests\StoreHouseholdRequest;
use App\Models\Household;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

final class HouseholdController extends Controller
{
    public function create(): View
    {
        return view('households.create', ['timezones' => timezone_identifiers_list()]);
    }

    public function store(StoreHouseholdRequest $request, ActivityLogger $activity, #[CurrentUser] User $user): RedirectResponse
    {
        // Both rows or neither: a household without its first Helper could never be managed.
        $household = DB::transaction(function () use ($request, $activity, $user): Household {
            $household = Household::create($request->validated());

            $household->members()->create([
                'user_id' => $user->id,
                'role' => HouseholdRole::Helper,
                'language' => $user->locale,
                'timezone' => $household->timezone,
            ]);

            $activity->record(ActivityAction::HouseholdCreated, $household->id, $household);

            return $household;
        });

        return redirect()->route('households.show', $household);
    }

    public function show(Household $household, #[CurrentUser] User $user): View
    {
        $isHelper = $household->hasHelper($user);

        return view('households.show', [
            'household' => $household,
            'members' => $household->members()->with('user')->orderBy('id')->get(),
            'documents' => $household->documents()->with('uploader')->latest()->get(),
            'isHelper' => $isHelper,
            'invitations' => $isHelper
                ? $household->invitations()->pending()->latest()->get()
                : collect(),
            'roles' => HouseholdRole::cases(),
            'languages' => Language::cases(),
            'timezones' => timezone_identifiers_list(),
        ]);
    }
}
