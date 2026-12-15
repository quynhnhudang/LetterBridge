<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Api\TokenAbility;
use App\Http\Requests\StoreApiTokenRequest;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Laravel\Sanctum\NewAccessToken;

/**
 * A person's own API tokens (D24): create one, see when each was last
 * used, revoke it. Creating and revoking are logged in the household's
 * activity, without the token's name or secret.
 */
final class ApiTokenController extends Controller
{
    /** Tokens stop working after this many days (D24). */
    private const int LIFETIME_DAYS = 90;

    public function index(#[CurrentUser] User $user): View
    {
        return view('api-tokens.index', [
            'tokens' => $user->tokens()->orderByDesc('id')->get(),
            'inHousehold' => $user->membership()->exists(),
            'abilities' => TokenAbility::cases(),
        ]);
    }

    /**
     * Shows the new token once, in this response only: it is never put in
     * the session, which is stored in the database unencrypted.
     */
    public function store(StoreApiTokenRequest $request, ActivityLogger $activity, #[CurrentUser] User $user): Response
    {
        $householdId = (string) $user->membership()->value('household_id');

        $token = DB::transaction(function () use ($request, $activity, $user, $householdId): NewAccessToken {
            $token = $user->createToken($request->string('name')->toString(), $request->abilities(), now()->addDays(self::LIFETIME_DAYS));

            $activity->record(ActivityAction::TokenCreated, $householdId, $token->accessToken, [
                'abilities' => implode(' ', $request->abilities()),
            ]);

            return $token;
        });

        return response()
            ->view('api-tokens.created', ['plainTextToken' => $token->plainTextToken, 'token' => $token->accessToken], Response::HTTP_CREATED)
            ->header('Cache-Control', 'no-store');
    }

    /**
     * Only the person's own tokens can be found here; any other ID is a 404.
     */
    public function destroy(int $token, ActivityLogger $activity, #[CurrentUser] User $user): RedirectResponse
    {
        $accessToken = $user->tokens()->whereKey($token)->firstOrFail();
        $householdId = $user->membership()->value('household_id');

        DB::transaction(function () use ($accessToken, $activity, $householdId): void {
            $accessToken->delete();

            if (is_string($householdId)) {
                $activity->record(ActivityAction::TokenRevoked, $householdId, $accessToken);
            }
        });

        return redirect()->route('api-tokens.index')->with('status', __('Token revoked. It no longer works.'));
    }
}
