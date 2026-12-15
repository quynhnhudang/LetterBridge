<?php

declare(strict_types=1);

namespace App\Activity;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Writes to the append-only activity log. Call it inside the same database
 * transaction as the change it records, so both are saved or neither is.
 */
final readonly class ActivityLogger
{
    public function __construct(private Request $request) {}

    /**
     * @param  array<string, scalar|null>  $metadata  IDs, roles, MIME types and sizes only; "via" is added for API requests
     */
    public function record(ActivityAction $action, string $householdId, Model $subject, array $metadata = []): void
    {
        $user = $this->request->user();
        $actorId = $user?->getAuthIdentifier();

        // Marks actions taken with an API token, so Helpers can tell a script's
        // action from a person's. Without a token, currentAccessToken() is null.
        $token = $user instanceof User ? $user->currentAccessToken() : null;

        if ($token instanceof PersonalAccessToken) {
            $metadata['via'] = 'api';
        }

        ActivityLog::create([
            'household_id' => $householdId,
            'actor_id' => is_int($actorId) ? $actorId : null,
            'action' => $action,
            'subject_type' => class_basename($subject),
            'subject_id' => (string) $subject->getKey(),
            'metadata' => $metadata === [] ? null : $metadata,
            'ip' => $this->request->ip(),
        ]);
    }
}
