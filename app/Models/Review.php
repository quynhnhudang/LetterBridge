<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One round of a Helper's review of a letter: confirmed once, and possibly
 * reopened later (decision D12). Earlier rounds stay as history.
 *
 * @property int $id
 * @property string $document_id
 * @property int $round
 * @property int|null $confirmed_by
 * @property Carbon $confirmed_at
 * @property int|null $reopened_by
 * @property Carbon|null $reopened_at
 * @property-read Document $document
 * @property-read Collection<int, FieldReview> $fields
 */
#[Fillable(['document_id', 'round', 'confirmed_by', 'confirmed_at', 'reopened_by', 'reopened_at'])]
final class Review extends Model
{
    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<FieldReview, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(FieldReview::class)->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'round' => 'integer',
            'confirmed_at' => 'datetime',
            'reopened_at' => 'datetime',
        ];
    }
}
