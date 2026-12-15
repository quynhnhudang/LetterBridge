<?php

declare(strict_types=1);

namespace App\Review;

use App\Models\Document;
use App\Models\DocumentText;
use App\Models\ExtractedField;
use App\Models\FieldReview;
use App\Vault\DocumentVault;
use App\Vault\VaultEntry;
use Letterbridge\Domain\Extraction\FieldName;
use Letterbridge\Domain\Extraction\ReviewStatus;

/**
 * Decrypts what the review page needs: each page's text, each proposal and,
 * for a reopened letter, what was confirmed last time. Call it only after
 * checking that the person may review the document.
 */
final readonly class LoadReview
{
    public function __construct(private DocumentVault $vault) {}

    /**
     * @return array{fields: array<string, ReviewField>, pages: array<int, string>, confirmedBefore: bool}
     */
    public function for(Document $document): array
    {
        $entry = $document->vaultEntry();
        $proposals = $this->proposals($document);
        $previous = $document->latestReview?->fields->keyBy(fn (FieldReview $field): string => $field->field->value);
        $fields = [];

        foreach (FieldName::cases() as $name) {
            $proposal = $proposals[$name->value] ?? null;
            $proposed = $proposal === null ? null : $this->blankToNull($this->vault->decryptText($entry, $document->id, ExtractedField::valuePurpose($name), $proposal->encrypted_value));

            $fields[$name->value] = new ReviewField(
                $name,
                $previous === null ? $proposed : $this->confirmedValue($document, $entry, $previous->get($name->value), $proposed),
                $proposed,
                $proposal?->confidence,
                $proposal?->source(),
                $previous !== null,
            );
        }

        $pages = [];
        foreach ($document->texts as $text) {
            $pages[$text->page] = $this->vault->decryptText($entry, $document->id, DocumentText::purpose($text->page), $text->encrypted_text);
        }

        return ['fields' => $fields, 'pages' => $pages, 'confirmedBefore' => $previous !== null];
    }

    /**
     * @return array<string, ExtractedField>
     */
    private function proposals(Document $document): array
    {
        $proposals = [];

        foreach ($document->extraction->fields ?? [] as $field) {
            $proposals[$field->field->value] = $field;
        }

        return $proposals;
    }

    /** An accepted field kept the proposal; a corrected one has its own value. */
    private function confirmedValue(Document $document, VaultEntry $entry, ?FieldReview $decision, ?string $proposed): ?string
    {
        if ($decision?->status !== ReviewStatus::Corrected) {
            return $proposed;
        }

        return $this->blankToNull($this->vault->decryptText($entry, $document->id, FieldReview::correctionPurpose($decision->field), (string) $decision->encrypted_correction));
    }

    /** An empty value means nothing was found or the Helper cleared the field. */
    private function blankToNull(string $value): ?string
    {
        return $value === '' ? null : $value;
    }
}
