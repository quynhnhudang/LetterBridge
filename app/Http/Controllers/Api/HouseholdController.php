<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\HouseholdResource;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class HouseholdController extends Controller
{
    /** The households the token's owner belongs to (one, for now). */
    public function index(#[CurrentUser] User $user): AnonymousResourceCollection
    {
        return HouseholdResource::collection($user->membership()->with('household')->get());
    }
}
