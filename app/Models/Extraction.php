<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The fields proposed for one document.
 *
 * @property int $id
 * @property string $document_id
 * @property string $extractor
 * @property-read Document $document
 * @property-read Collection<int, ExtractedField> $fields
 */
#[Fillable(['document_id', 'extractor'])]
final class Extraction extends Model
{
    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<ExtractedField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(ExtractedField::class)->orderBy('id');
    }
}
