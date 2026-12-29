<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\GrowthCircleDistribution;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GrowthCircleDistribution
 */
class GrowthCircleDistributionResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $nation = $this->nation;
        $account = $this->account;

        return [
            'id' => $this->id,
            'cycle_date' => $this->cycle_date?->toDateString(),
            'nation_id' => (int) $this->nation_id,
            'nation_name' => $nation?->nation_name,
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
            'resources' => collect(GrowthCircleDistribution::distributionResourceKeys())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
