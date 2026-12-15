<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Document;
use App\Models\Household;
use App\Models\Obligation;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;
use Letterbridge\Domain\Document\DocumentStatus;
use Letterbridge\Domain\Extraction\DocumentType;
use Letterbridge\Domain\Obligation\ObligationStatus;

/**
 * Synthetic deadlines for tests, each with its own confirmed document.
 *
 * @extends Factory<Obligation>
 */
final class ObligationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'household_id' => Household::factory(),
            'document_id' => fn (array $attributes) => Document::factory()->create([
                'household_id' => $attributes['household_id'],
                'status' => DocumentStatus::Confirmed,
            ])->id,
            'review_id' => fn (array $attributes) => Review::query()->create([
                'document_id' => $attributes['document_id'],
                'round' => Review::query()->where('document_id', $attributes['document_id'])->max('round') + 1,
                'confirmed_at' => now(),
            ])->id,
            'document_type' => DocumentType::Bill,
            'due_at' => now()->addDays(fake()->numberBetween(1, 60))->endOfDay(),
            'amount_cents' => fake()->numberBetween(1_000, 50_000),
            'account_last4' => '0000',
            'status' => ObligationStatus::Open,
        ];
    }
}
