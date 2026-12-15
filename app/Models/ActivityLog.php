<?php

declare(strict_types=1);

namespace App\Models;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogIsAppendOnly;
use App\Activity\AppendOnlyBuilder;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One row per thing that happened. Rows are inserted and never changed.
 *
 * Never put document text, extracted values, file names or email addresses
 * in metadata: IDs, roles, MIME types and sizes only.
 *
 * @property int $id
 * @property string $household_id
 * @property int|null $actor_id
 * @property ActivityAction $action
 * @property string $subject_type
 * @property string $subject_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip
 * @property Carbon $created_at
 */
#[Table('activity_log')]
#[Fillable(['household_id', 'actor_id', 'action', 'subject_type', 'subject_id', 'metadata', 'ip'])]
#[UseEloquentBuilder(AppendOnlyBuilder::class)]
final class ActivityLog extends Model
{
    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        self::updating(fn (): never => throw ActivityLogIsAppendOnly::forOperation('update'));
        self::deleting(fn (): never => throw ActivityLogIsAppendOnly::forOperation('delete'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ActivityAction::class,
            'metadata' => 'array',
        ];
    }
}
