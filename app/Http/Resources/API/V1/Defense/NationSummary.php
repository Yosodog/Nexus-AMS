<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\Nation;

/**
 * The few public facts about a nation that defense endpoints attach to their records.
 */
class NationSummary
{
    /**
     * @return array{id: int, nation_name: string|null, leader_name: string|null, alliance_id: int|null}|null
     */
    public static function from(?Nation $nation): ?array
    {
        if ($nation === null) {
            return null;
        }

        return [
            'id' => (int) $nation->id,
            'nation_name' => $nation->nation_name,
            'leader_name' => $nation->leader_name,
            'alliance_id' => $nation->alliance_id === null ? null : (int) $nation->alliance_id,
        ];
    }
}
