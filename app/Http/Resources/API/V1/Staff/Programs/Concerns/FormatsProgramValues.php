<?php

namespace App\Http\Resources\API\V1\Staff\Programs\Concerns;

use App\Models\Nation;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

trait FormatsProgramValues
{
    /**
     * ISO-8601 for timestamps, including columns the model leaves as plain strings.
     */
    protected function iso(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return ($value instanceof CarbonInterface ? $value : Carbon::parse($value))->toIso8601String();
    }

    /**
     * @return array{id: int, leader_name: string|null, nation_name: string|null}|null
     */
    protected function nationSummary(?Nation $nation): ?array
    {
        if ($nation === null) {
            return null;
        }

        return [
            'id' => (int) $nation->id,
            'leader_name' => $nation->leader_name,
            'nation_name' => $nation->nation_name,
        ];
    }
}
