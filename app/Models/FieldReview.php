<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;

/**
 * What the Helper did with one field in one round, compared with the
 * proposal. A correction is encrypted with the document's file key and
 * never decrypted automatically: code that needs it calls
 * DocumentVault::decryptText() with correctionPurpose(), after authorization.
 *
 * @property int $id
 * @property int $review_id
 * @property FieldName $field
 * @property ReviewStatus $status
 * @property string|null $encrypted_correction
 * @property-read Review $review
 */
#[Fillable(['review_id', 'field', 'status', 'encrypted_correction'])]
#[Hidden(['encrypted_correction'])]
final class FieldReview extends Model
{
    /**
     * The associated data names the document and the field, not the round,
     * so corrections moved from the old table still decrypt (see the
     * create_review_rounds migration).
     */
    public static function correctionPurpose(FieldName $field): string
    {
        return 'correction:'.$field->value;
    }

    /**
     * @return BelongsTo<Review, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'field' => FieldName::class,
            'status' => ReviewStatus::class,
        ];
    }
}
