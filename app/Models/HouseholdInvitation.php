<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\HouseholdInvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Letterbridge\Domain\Household\HouseholdRole;
use Letterbridge\Domain\Language;

/**
 * @property string $id
 * @property string $household_id
 * @property string $email
 * @property HouseholdRole $role
 * @property Language $language
 * @property string $timezone
 * @property int $invited_by
 * @property Carbon $expires_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $email_failed_at
 * @property-read Household $household
 * @property-read User $inviter
 */
#[Fillable(['household_id', 'email', 'role', 'language', 'timezone', 'invited_by', 'expires_at'])]
final class HouseholdInvitation extends Model
{
    /** @use HasFactory<HouseholdInvitationFactory> */
    use HasFactory, HasUuids;

    public const int VALID_FOR_DAYS = 7;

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
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null && $this->expires_at->isFuture();
    }

    public function isFor(User $user): bool
    {
        return strcasecmp($this->email, $user->email) === 0;
    }

    /**
     * The link in the invitation email. Laravel signs it with APP_KEY, so the
     * ID cannot be changed, and the signature stops working at expires_at.
     */
    public function signedUrl(): string
    {
        return URL::temporarySignedRoute('invitations.show', $this->expires_at, ['invitation' => $this->id]);
    }

    /**
     * @param  Builder<HouseholdInvitation>  $query
     */
    protected function scopePending(Builder $query): void
    {
        $query->whereNull('accepted_at')->where('expires_at', '>', now());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => HouseholdRole::class,
            'language' => Language::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'email_failed_at' => 'datetime',
        ];
    }
}
