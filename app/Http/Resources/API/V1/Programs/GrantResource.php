<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\GrantApplication;
use App\Models\Grants;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A grant program a member can apply for.
 *
 * @mixin Grants
 */
class GrantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'description' => $this->description,
            'is_one_time' => (bool) $this->is_one_time,
            'payout' => collect(GrantApplication::PAYOUT_COLUMNS)
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
        ];
    }
}
