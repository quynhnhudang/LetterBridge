<?php

declare(strict_types=1);

namespace App\Uploads;

use App\Activity\ActivityAction;
use App\Activity\ActivityLogger;
use App\Jobs\ReadDocument;
use App\Models\Document;
use App\Models\Household;
use App\Models\User;
use App\Vault\DocumentVault;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Letterbridge\Domain\Document\DocumentStatus;
use LogicException;
use Throwable;

/**
 * Turns a validated upload into an encrypted, stored document:
 * hash the original → reject duplicates → strip image metadata → encrypt →
 * save → queue reading.
 */
final readonly class StoreDocument
{
    public function __construct(
        private DocumentVault $vault,
        private ImageSanitizer $sanitizer,
        private ActivityLogger $activity,
    ) {}

    /**
     * @throws DuplicateDocument
     * @throws UnreadableImage
     */
    public function handle(Household $household, User $uploader, UploadedFile $file): Document
    {
        $originalPath = (string) $file->getRealPath();
        $type = FileType::detect($originalPath)
            ?? throw new LogicException('StoreDocumentRequest should have rejected this file type.');

        // Hash the bytes as uploaded. Re-encoding an image twice could give
        // different bytes, which would hide a duplicate.
        $sha256 = (string) hash_file('sha256', $originalPath);

        if ($household->documents()->where('sha256', $sha256)->exists()) {
            throw DuplicateDocument::inHousehold();
        }

        $plaintextPath = $type->isImage() ? $this->sanitizer->sanitize($originalPath, $type) : $originalPath;
        $documentId = (string) Str::uuid7();

        try {
            $entry = $this->vault->encrypt($plaintextPath, $documentId);
            $sizeBytes = (int) filesize($plaintextPath);
        } finally {
            // The cleaned copy is plaintext on disk, so remove it straight away.
            // PHP deletes the original upload itself when the request ends.
            if ($plaintextPath !== $originalPath) {
                unlink($plaintextPath);
            }
        }

        $document = new Document([
            'household_id' => $household->id,
            'uploaded_by' => $uploader->id,
            'original_name' => $file->getClientOriginalName(),
            'mime' => $type->value,
            'size_bytes' => $sizeBytes,
            'sha256' => $sha256,
            'vault_path' => $entry->path,
            'wrapped_key' => $entry->wrappedKey,
            'status' => DocumentStatus::Uploaded,
        ]);
        $document->id = $documentId;

        try {
            DB::transaction(function () use ($document): void {
                $document->save();

                $this->activity->record(ActivityAction::DocumentUploaded, $document->household_id, $document, [
                    'mime' => $document->mime,
                    'size_bytes' => $document->size_bytes,
                ]);
            });
        } catch (Throwable $e) {
            // The row was not saved, so nothing points at the encrypted file:
            // remove it whatever went wrong, or it would stay on disk for ever.
            $this->vault->delete($entry);

            // Two uploads of the same file at the same moment: the database's
            // unique (household_id, sha256) index lets only one through.
            if ($e instanceof UniqueConstraintViolationException) {
                throw DuplicateDocument::inHousehold();
            }

            throw $e;
        }

        // Queued only now that the row is committed, so the worker can find it.
        ReadDocument::dispatch($document);

        return $document;
    }
}
