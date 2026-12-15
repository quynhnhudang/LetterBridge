<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Obligation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Letterbridge\Domain\Extraction\Money;

/**
 * A deadline as the API shows it: the same facts as the deadlines page, and
 * nothing read from the letter beyond them (D23).
 *
 * @mixin Obligation
 */
final class ObligationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Obligation $obligation */
        $obligation = $this->resource;

        return [
            'id' => $obligation->id,
            'document_id' => $obligation->document_id,
            'type' => $obligation->document_type->value,
            'status' => $obligation->status->value,
            'counterparty' => $obligation->counterparty?->name,
            // The due day in the household's time zone, and the exact end of that day in UTC.
            'due_date' => $obligation->due_at?->timezone($obligation->household->timezone)->toDateString(),
            'due_at' => $obligation->due_at?->toIso8601ZuluString(),
            'amount_cents' => $obligation->amount_cents,
            'amount' => $obligation->amount_cents === null ? null : Money::fromCents($obligation->amount_cents)->format(),
            'account_last4' => $obligation->account_last4,
            'status_changed_at' => $obligation->status_changed_at?->toIso8601ZuluString(),
        ];
    }
}
