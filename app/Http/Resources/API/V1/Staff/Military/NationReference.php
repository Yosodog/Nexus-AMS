<?php

namespace App\Http\Resources\API\V1\Staff\Military;

use App\Models\Nation;

/**
 * The few public facts about a nation that staff military endpoints attach to their records.
 */
class NationReference
{
    /**
     * @return array{id: int, leader_name: string|null, nation_name: string|null}|null
     */
    public static function from(?Nation $nation): ?array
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

    public static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }
}
