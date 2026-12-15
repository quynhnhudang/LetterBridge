<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Document;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A letter's status only (D23): never its file name, text or field values.
 *
 * @mixin Document
 */
final class DocumentStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Document $document */
        $document = $this->resource;

        return [
            'id' => $document->id,
            'status' => $document->status->value,
            'failure_reason' => $document->failure_reason?->value,
            'page_count' => $document->page_count,
            'uploaded_at' => $document->created_at->toIso8601ZuluString(),
            // The open or most recent deadline from this letter, once a Helper confirmed it.
            'obligation_id' => $document->obligation?->id,
        ];
    }
}
