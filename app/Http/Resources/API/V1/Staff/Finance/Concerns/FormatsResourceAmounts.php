<?php

namespace App\Http\Resources\API\V1\Staff\Finance\Concerns;

use App\Services\PWHelperService;

trait FormatsResourceAmounts
{
    /**
     * Money and the eleven game resources of a record, as floats keyed by resource name.
     *
     * @param  object|array<string, mixed>  $source
     * @return array<string, float>
     */
    protected function resourceAmounts(object|array $source): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [$resource => (float) (data_get($source, $resource) ?? 0)])
            ->all();
    }
}
