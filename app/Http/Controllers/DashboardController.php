<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(#[CurrentUser] User $user): View|RedirectResponse
    {
        $membership = $user->membership;

        if ($membership !== null) {
            return redirect()->route('households.show', $membership->household_id);
        }

        return view('dashboard');
    }
}
