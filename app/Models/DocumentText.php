<?php

declare(strict_types=1);

namespace App\Models;

use App\Reading\ReadMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text read from one page of a document. The text is stored encrypted
 * with the document's file key and is never decrypted automatically: code
 * that needs it calls DocumentVault::decryptText() with purpose() after
 * checking the person may see the document.
 *
 * @property int $id
 * @property string $document_id
 * @property int $page
 * @property ReadMethod $method
 * @property string $encrypted_text
 * @property int $word_count
 * @property-read Document $document
 */
#[Fillable(['document_id', 'page', 'method', 'encrypted_text', 'word_count'])]
#[Hidden(['encrypted_text'])]
final class DocumentText extends Model
{
    public static function purpose(int $page): string
    {
        return 'page:'.$page;
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'method' => ReadMethod::class,
            'page' => 'integer',
            'word_count' => 'integer',
        ];
    }
}
