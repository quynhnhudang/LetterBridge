<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HouseholdMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/**
 * @property int $id
 * @property string $household_id
 * @property int $user_id
 * @property HouseholdRole $role
 * @property Language $language
 * @property string $timezone
 * @property bool $reminders_enabled
 * @property-read Household $household
 * @property-read User $user
 */
#[Fillable(['household_id', 'user_id', 'role', 'language', 'timezone', 'reminders_enabled'])]
final class HouseholdMember extends Model
{
    /** @use HasFactory<HouseholdMemberFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => HouseholdRole::class,
            'language' => Language::class,
            'reminders_enabled' => 'boolean',
        ];
    }
}
