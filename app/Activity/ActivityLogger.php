<?php

declare(strict_types=1);

namespace App\Activity;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * Writes to the append-only activity log. Call it inside the same database
 * transaction as the change it records, so both are saved or neither is.
 */
final readonly class ActivityLogger
{
    public function __construct(private Request $request) {}

    /**
     * @param  array<string, scalar|null>  $metadata  IDs, roles, MIME types and sizes only
     */
    public function record(ActivityAction $action, string $householdId, Model $subject, array $metadata = []): void
    {
        $actorId = $this->request->user()?->getAuthIdentifier();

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
