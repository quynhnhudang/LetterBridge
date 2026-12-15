<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\ObligationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Letterbridge\Domain\Extraction\DocumentType;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * A deadline a Helper confirmed from a letter.
 *
 * @property string $id
 * @property string $household_id
 * @property string $document_id
 * @property int $review_id
 * @property int|null $counterparty_id
 * @property DocumentType $document_type
 * @property Carbon|null $due_at
 * @property int|null $amount_cents
 * @property string|null $account_last4
 * @property ObligationStatus $status
 * @property int|null $confirmed_by
 * @property int|null $status_changed_by
 * @property Carbon|null $status_changed_at
 * @property-read Household $household
 * @property-read Document $document
 * @property-read Counterparty|null $counterparty
 * @property-read Review $review
 */
#[Fillable(['household_id', 'document_id', 'review_id', 'counterparty_id', 'document_type', 'due_at', 'amount_cents', 'account_last4', 'status', 'confirmed_by'])]
final class Obligation extends Model
{
    /** @use HasFactory<ObligationFactory> */
    use HasFactory, HasUuids;

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<Review, $this>
     */
    public function review(): BelongsTo
    {
        return $this->belongsTo(Review::class);
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'status' => ObligationStatus::class,
            'due_at' => 'datetime',
            'amount_cents' => 'integer',
            'status_changed_at' => 'datetime',
        ];
    }
}
