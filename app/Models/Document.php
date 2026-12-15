<?php

declare(strict_types=1);

namespace App\Models;

use App\Vault\VaultEntry;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Document\ReadFailure;

/**
 * @property string $id
 * @property string $household_id
 * @property int|null $uploaded_by
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 * @property string $vault_path
 * @property string $wrapped_key
 * @property DocumentStatus $status
 * @property ReadFailure|null $failure_reason
 * @property int|null $page_count
 * @property Carbon $created_at
 * @property-read Household $household
 * @property-read User|null $uploader
 * @property-read Collection<int, DocumentText> $texts
 */
#[Fillable(['household_id', 'uploaded_by', 'original_name', 'mime', 'size_bytes', 'sha256', 'vault_path', 'wrapped_key', 'status'])]
#[Hidden(['vault_path', 'wrapped_key'])]
final class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory, HasUuids;

    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @return HasMany<DocumentText, $this>
     */
    public function texts(): HasMany
    {
        return $this->hasMany(DocumentText::class)->orderBy('page');
    }

    public function vaultEntry(): VaultEntry
    {
        return new VaultEntry($this->vault_path, $this->wrapped_key);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'original_name' => 'encrypted',
            'status' => DocumentStatus::class,
            'failure_reason' => ReadFailure::class,
            'size_bytes' => 'integer',
            'page_count' => 'integer',
        ];
    }
}
