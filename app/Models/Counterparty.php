<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Who a household's letters come from. The name is not encrypted (D8).
 *
 * @property int $id
 * @property string $household_id
 * @property string $name
 * @property-read Household $household
 */
#[Fillable(['household_id', 'name'])]
final class Counterparty extends Model
{
    /**
     * @return BelongsTo<Household, $this>
     */
    public function household(): BelongsTo
    {
        return $this->belongsTo(Household::class);
    }
}
