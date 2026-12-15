<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Letterbridge\Domain\Reminder\ReminderKind;

/**
 * A reminder claimed for one member and one deadline. sent_at stays empty
 * when the deadline was closed or reminders were turned off before it went out.
 *
 * @property int $id
 * @property string $obligation_id
 * @property int $household_member_id
 * @property ReminderKind $kind
 * @property Carbon $scheduled_for
 * @property Carbon|null $sent_at
 * @property-read Obligation $obligation
 * @property-read HouseholdMember $member
 */
#[Fillable(['obligation_id', 'household_member_id', 'kind', 'scheduled_for', 'sent_at'])]
final class ReminderDelivery extends Model
{
    /**
     * @return BelongsTo<Obligation, $this>
     */
    public function obligation(): BelongsTo
    {
        return $this->belongsTo(Obligation::class);
    }

    /**
     * @return BelongsTo<HouseholdMember, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(HouseholdMember::class, 'household_member_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ReminderKind::class,
            'scheduled_for' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }
}
