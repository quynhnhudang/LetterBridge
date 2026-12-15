<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HouseholdFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Letterbridge\Domain\Household\HouseholdRole;

/**
 * @property string $id
 * @property string $name
 * @property string $timezone
 * @property bool $ai_processing_enabled
 */
#[Fillable(['name', 'timezone'])]
final class Household extends Model
{
    /** @use HasFactory<HouseholdFactory> */
    use HasFactory, HasUuids;

    /**
     * @return HasMany<HouseholdMember, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(HouseholdMember::class);
    }

    /**
     * @return HasMany<HouseholdInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(HouseholdInvitation::class);
    }

    /**
     * @return HasMany<Document, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    /**
     * @return HasMany<Obligation, $this>
     */
    public function obligations(): HasMany
    {
        return $this->hasMany(Obligation::class);
    }

    /**
     * @return HasMany<Counterparty, $this>
     */
    public function counterparties(): HasMany
    {
        return $this->hasMany(Counterparty::class);
    }

    public function memberFor(User $user): ?HouseholdMember
    {
        return $this->members()->whereBelongsTo($user)->first();
    }

    public function hasMember(User $user): bool
    {
        return $this->members()->whereBelongsTo($user)->exists();
    }

    public function hasHelper(User $user): bool
    {
        return $this->members()->whereBelongsTo($user)->where('role', HouseholdRole::Helper)->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'ai_processing_enabled' => 'boolean',
        ];
    }
}
