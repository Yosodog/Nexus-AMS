<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\Account;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Small formatting helpers shared by the program resources.
 */
trait FormatsProgramValues
{
    /**
     * @return array{id: int, name: string}|null
     */
    protected function accountSummary(?Account $account): ?array
    {
        return $account === null ? null : [
            'id' => (int) $account->id,
            'name' => (string) $account->name,
        ];
    }

    protected function isoDate(DateTimeInterface|string|null $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse($value))->toIso8601String();
    }

    protected function nullableFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
