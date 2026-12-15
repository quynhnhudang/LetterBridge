<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Household;
use App\Models\HouseholdMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A household the token's owner belongs to, with their role in it.
 *
 * @mixin HouseholdMember
 */
final class HouseholdResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var HouseholdMember $membership */
        $membership = $this->resource;
        /** @var Household $household */
        $household = $membership->household;

        return [
            'id' => $household->id,
            'name' => $household->name,
            'timezone' => $household->timezone,
            'role' => $membership->role->value,
        ];
    }
}
