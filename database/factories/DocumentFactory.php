<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Document;
use App\Models\Household;
use App\Vault\DocumentVault;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Letterbridge\Domain\Document\DocumentStatus;

/**
 * Makes documents backed by a real encrypted file, so downloads work in tests.
 * The content is a short synthetic placeholder, never a real letter.
 *
 * @extends Factory<Document>
 */
final class DocumentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'uploaded_by' => null,
            'original_name' => 'test-letter-'.fake()->unique()->numberBetween(1000, 999999).'.pdf',
            'mime' => 'application/pdf',
            'status' => DocumentStatus::Uploaded,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Document $document): void {
            $document->id = (string) Str::uuid7();
            $contents = "%PDF-1.4\n% Synthetic Letterbridge test document {$document->id}\n%%EOF\n";

            $path = (string) tempnam(sys_get_temp_dir(), 'lb-factory-');
            file_put_contents($path, $contents);
            $entry = app(DocumentVault::class)->encrypt($path, $document->id);
            unlink($path);

            $document->forceFill([
                'vault_path' => $entry->path,
                'wrapped_key' => $entry->wrappedKey,
                'size_bytes' => strlen($contents),
                'sha256' => hash('sha256', $contents),
            ]);
        });
    }
}
