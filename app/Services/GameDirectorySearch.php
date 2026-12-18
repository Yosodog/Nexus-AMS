<?php

namespace App\Services;

use App\Models\Alliance;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Builder;

/**
 * Text search over synced game nations and alliances. Shared by the Discord bot
 * directory and the public API so both match and rank results the same way.
 */
class GameDirectorySearch
{
    /**
     * Nations whose ID, nation name or leader name matches, exact name matches first.
     *
     * @return Builder<Nation>
     */
    public function nations(string $query): Builder
    {
        $query = trim($query);
        $escaped = addcslashes($query, '%_\\');

        return Nation::query()
            ->where(function (Builder $nationQuery) use ($query, $escaped): void {
                if (ctype_digit($query)) {
                    $nationQuery->orWhere('id', (int) $query);
                }

                $nationQuery
                    ->orWhere('nation_name', 'like', "%{$escaped}%")
                    ->orWhere('leader_name', 'like', "%{$escaped}%");
            })
            ->orderByRaw('CASE WHEN nation_name = ? THEN 0 WHEN leader_name = ? THEN 1 ELSE 2 END', [$query, $query])
            ->orderBy('nation_name');
    }

    /**
     * Alliances whose ID, name or acronym matches, exact matches first, then by rank.
     *
     * @return Builder<Alliance>
     */
    public function alliances(string $query): Builder
    {
        $query = trim($query);
        $escaped = addcslashes($query, '%_\\');

        return Alliance::query()
            ->where(function (Builder $allianceQuery) use ($query, $escaped): void {
                if (ctype_digit($query)) {
                    $allianceQuery->orWhere('id', (int) $query);
                }

                $allianceQuery
                    ->orWhere('name', 'like', "%{$escaped}%")
                    ->orWhere('acronym', 'like', "%{$escaped}%");
            })
            ->orderByRaw('CASE WHEN name = ? THEN 0 WHEN acronym = ? THEN 1 ELSE 2 END', [$query, $query])
            ->orderBy('rank');
    }
}
