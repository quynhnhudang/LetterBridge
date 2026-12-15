<?php

declare(strict_types=1);

namespace App\Review;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Models\Document;
use App\Models\ExtractedField;
use App\Models\FieldReview;
use App\Models\Obligation;
use App\Models\Review;
use App\Models\User;
use App\Vault\DocumentVault;
use Illuminate\Support\Facades\DB;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\DocumentType;
use Letterbridge\Domain\Extraction\DueDate;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\Money;
use Letterbridge\Domain\Extraction\ReviewStatus;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * The Helper's confirmation, all in one transaction: start a new round of
 * review, record what they did with each field, save the sender, create the
 * deadline, mark the document confirmed, and log it. Either all of it
 * happens or none of it.
 */
final readonly class ConfirmReview
{
    public function __construct(
        private DocumentVault $vault,
        private ActivityLogger $activity,
    ) {}

    /**
     * Returns null, changing nothing, when the document is no longer waiting
     * for review (for example after a double click on "Confirm").
     *
     * @param  array<string, string|null>  $input  validated by ConfirmReviewRequest
     */
    public function handle(Document $document, User $reviewer, array $input): ?Obligation
    {
        $values = $this->normalize($input);

        return DB::transaction(function () use ($document, $reviewer, $values): ?Obligation {
            // Lock the row, so two confirmations at once cannot both pass this check.
            $locked = Document::query()->whereKey($document->id)->lockForUpdate()->first();

            if ($locked?->status !== DocumentStatus::NeedsReview) {
                return null;
            }

            $review = $locked->reviews()->create([
                'round' => (int) $locked->reviews()->max('round') + 1,
                'confirmed_by' => $reviewer->id,
                'confirmed_at' => now(),
            ]);
            $corrected = $this->recordFieldReviews($locked, $review, $values);
            $household = $locked->household;

            $counterparty = $household->counterparties()->firstOrCreate(['name' => $values[FieldName::Counterparty->value]]);
            $obligation = $household->obligations()->create([
                'document_id' => $locked->id,
                'review_id' => $review->id,
                'counterparty_id' => $counterparty->id,
                'document_type' => DocumentType::from($values[FieldName::DocumentType->value]),
                'due_at' => $values[FieldName::DueDate->value] === ''
                    ? null
                    : DueDate::fromString($values[FieldName::DueDate->value], $household->timezone)->deadlineUtc(),
                'amount_cents' => $values[FieldName::Amount->value] === '' ? null : Money::parse($values[FieldName::Amount->value])->cents,
                'account_last4' => $this->lastFour($values[FieldName::AccountReference->value]),
                'status' => ObligationStatus::Open,
                'confirmed_by' => $reviewer->id,
            ]);

            $locked->transitionTo(DocumentStatus::Confirmed);

            // Counts only: never a value.
            $this->activity->record(ActivityAction::DocumentConfirmed, $locked->household_id, $locked, [
                'round' => $review->round,
                'fields_corrected' => $corrected,
                'obligation_id' => $obligation->id,
            ]);

            return $obligation;
        });
    }

    /**
     * Records each field as accepted (the proposal, unchanged) or corrected,
     * and returns how many were corrected. Fields are always compared with
     * the software's proposal, also in later rounds. A field with no proposal
     * that the Helper filled in counts as a correction.
     *
     * @param  array<string, string>  $values
     */
    private function recordFieldReviews(Document $document, Review $review, array $values): int
    {
        $entry = $document->vaultEntry();
        $proposals = ($document->extraction->fields ?? collect())->keyBy(fn (ExtractedField $field): string => $field->field->value);
        $corrected = 0;

        foreach (FieldName::cases() as $name) {
            $value = $values[$name->value];
            $proposal = $proposals->get($name->value);

            if ($proposal === null && $value === '') {
                continue;
            }

            $proposed = $proposal === null
                ? ''
                : $this->vault->decryptText($entry, $document->id, ExtractedField::valuePurpose($name), $proposal->encrypted_value);
            $isCorrection = $proposed !== $value;
            $corrected += $isCorrection ? 1 : 0;

            $review->fields()->create([
                'field' => $name,
                'status' => $isCorrection ? ReviewStatus::Corrected : ReviewStatus::Accepted,
                'encrypted_correction' => $isCorrection
                    ? $this->vault->encryptText($entry, $document->id, FieldReview::correctionPurpose($name), $value)
                    : null,
            ]);
        }

        return $corrected;
    }

    /**
     * Brings submitted values into the same form as proposals, so an
     * unchanged value compares equal: "$1,250" becomes "1250.00".
     *
     * @param  array<string, string|null>  $input
     * @return array<string, string>
     */
    private function normalize(array $input): array
    {
        $values = [];

        foreach (FieldName::cases() as $name) {
            $values[$name->value] = trim((string) ($input[$name->value] ?? ''));
        }

        if ($values[FieldName::Amount->value] !== '') {
            $values[FieldName::Amount->value] = Money::parse($values[FieldName::Amount->value])->toDecimal();
        }

        return $values;
    }

    /** Only the last 4 letters or digits of an account reference are kept in the clear (D8). */
    private function lastFour(string $reference): ?string
    {
        $characters = (string) preg_replace('/[^A-Za-z0-9]/', '', $reference);

        return $characters === '' ? null : strtoupper(substr($characters, -4));
    }
}
