<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Letterbridge\Domain\Extraction\Confidence;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Extraction\SourceSpan;

/**
 * One proposed field and what the Helper did with it. The value and the
 * correction are encrypted with the document's file key and never decrypted
 * automatically: code that needs them calls DocumentVault::decryptText()
 * with valuePurpose() or correctionPurpose(), after authorization.
 *
 * @property int $id
 * @property int $extraction_id
 * @property FieldName $field
 * @property string $encrypted_value
 * @property Confidence $confidence
 * @property int|null $source_page
 * @property int|null $source_start
 * @property int|null $source_end
 * @property ReviewStatus $status
 * @property string|null $encrypted_correction
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property-read Extraction $extraction
 */
#[Fillable(['extraction_id', 'field', 'encrypted_value', 'confidence', 'source_page', 'source_start', 'source_end', 'status', 'encrypted_correction', 'reviewed_by', 'reviewed_at'])]
#[Hidden(['encrypted_value', 'encrypted_correction'])]
final class ExtractedField extends Model
{
    public static function valuePurpose(FieldName $field): string
    {
        return 'field:'.$field->value;
    }

    public static function correctionPurpose(FieldName $field): string
    {
        return 'correction:'.$field->value;
    }

    /**
     * @return BelongsTo<Extraction, $this>
     */
    public function extraction(): BelongsTo
    {
        return $this->belongsTo(Extraction::class);
    }

    public function source(): ?SourceSpan
    {
        if ($this->source_page === null || $this->source_start === null || $this->source_end === null) {
            return null;
        }

        return new SourceSpan($this->source_page, $this->source_start, $this->source_end);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field' => FieldName::class,
            'confidence' => Confidence::class,
            'status' => ReviewStatus::class,
            'source_page' => 'integer',
            'source_start' => 'integer',
            'source_end' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }
}
