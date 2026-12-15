<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListObligationsRequest;
use App\Http\Resources\ObligationResource;
use App\Models\Household;
use App\Models\Obligation;
use App\Models\User;
use App\Obligations\ChangeObligationStatus;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * Deadlines over the API (D23). Authorization is on the routes, with the
 * same policies as the web pages, so outsiders get 404 here too.
 */
final class ObligationController extends Controller
{
    /** Deadlines with one status (default: open), soonest first; no due date last. */
    public function index(ListObligationsRequest $request, Household $household): AnonymousResourceCollection
    {
        $obligations = $household->obligations()
            ->with(['counterparty', 'household'])
            ->where('status', $request->status())
            ->orderByRaw('due_at is null')
            ->orderBy('due_at')
            ->get();

        return ObligationResource::collection($obligations);
    }

    public function show(Household $household, Obligation $obligation): ObligationResource
    {
        return new ObligationResource($obligation->load(['counterparty', 'household']));
    }

    public function done(Household $household, Obligation $obligation, ChangeObligationStatus $changeStatus, #[CurrentUser] User $user): JsonResponse
    {
        return $this->afterChange($obligation, $changeStatus->handle($obligation, ObligationStatus::Done, $user));
    }

    public function dismiss(Household $household, Obligation $obligation, ChangeObligationStatus $changeStatus, #[CurrentUser] User $user): JsonResponse
    {
        return $this->afterChange($obligation, $changeStatus->handle($obligation, ObligationStatus::Dismissed, $user));
    }

    /** 409 when someone else already changed it, as the web page says in words. */
    private function afterChange(Obligation $obligation, bool $changed): JsonResponse
    {
        if (! $changed) {
            return response()->json(['message' => __('Someone already marked that deadline done or dismissed it.')], JsonResponse::HTTP_CONFLICT);
        }

        return (new ObligationResource($obligation->refresh()->load(['counterparty', 'household'])))->response();
    }
}
