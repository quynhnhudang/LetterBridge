<?php

declare(strict_types=1);

namespace App\Review;

use App\Models\Document;
use App\Models\DocumentText;
use App\Models\ExtractedField;
use App\Vault\DocumentVault;
use Letterbridge\Domain\Extraction\FieldName;

/**
 * Decrypts what the review page needs: each page's text and each proposal.
 * Call it only after checking that the person may review the document.
 */
final readonly class LoadReview
{
    public function __construct(private DocumentVault $vault) {}

    /**
     * @return array{fields: array<string, ReviewField>, pages: array<int, string>}
     */
    public function for(Document $document): array
    {
        $entry = $document->vaultEntry();
        $fields = [];

        foreach (FieldName::cases() as $name) {
            $fields[$name->value] = new ReviewField($name);
        }

        foreach ($document->extraction->fields ?? [] as $field) {
            $fields[$field->field->value] = new ReviewField(
                $field->field,
                $this->vault->decryptText($entry, $document->id, ExtractedField::valuePurpose($field->field), $field->encrypted_value),
                $field->confidence,
                $field->source(),
            );
        }

        $pages = [];
        foreach ($document->texts as $text) {
            $pages[$text->page] = $this->vault->decryptText($entry, $document->id, DocumentText::purpose($text->page), $text->encrypted_text);
        }

        return ['fields' => $fields, 'pages' => $pages];
    }
}
