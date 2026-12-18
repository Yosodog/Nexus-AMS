<?php

namespace App\Http\Controllers\API\V1\Staff\Military;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\API\V1\Staff\Military\WarResource;
use App\Services\WarService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WarController extends ApiController
{
    /**
     * The active wars and war figures the staff wars page shows.
     */
    public function index(Request $request, WarService $warService): JsonResponse
    {
        $stats = $warService->getStats();
        $resourceUsage = $warService->getResourceUsageSummary();
        $sides = $warService->getAggressorDefenderSplit();

        return $this->ok([
            'stats' => [
                'active_wars' => (int) ($stats['total_ongoing'] ?? 0),
                'wars_last_7_days' => (int) ($stats['wars_last_7_days'] ?? 0),
                'average_duration_days' => (float) ($stats['avg_duration'] ?? 0),
                'money_looted_last_7_days' => (float) ($stats['total_looted'] ?? 0),
            ],
            'war_types' => collect($warService->getWarTypeDistribution())
                ->map(fn (mixed $count, int|string $type): array => ['war_type' => (string) $type, 'count' => (int) $count])
                ->values(),
            'war_starts_last_30_days' => collect($warService->getWarStartHistory())
                ->map(fn (mixed $count, int|string $date): array => ['date' => (string) $date, 'count' => (int) $count])
                ->values(),
            'top_nations' => collect($warService->getTopNationsWithActiveWars())
                ->map(fn (mixed $count, int|string $nationId): array => ['nation_id' => (int) $nationId, 'active_wars' => (int) $count])
                ->values(),
            'active_wars_by_member' => collect($warService->getActiveWarsByNation())
                ->map(fn (mixed $count, int|string $leaderName): array => ['leader_name' => (string) $leaderName, 'active_wars' => (int) $count])
                ->values(),
            'resources_used_last_30_days' => collect($resourceUsage)
                ->map(fn (array $usage): float => (float) ($usage['used'] ?? 0))
                ->all(),
            'damage_last_30_days' => collect($warService->getDamageDealtVsTaken())
                ->map(fn (array $damage): array => [
                    'dealt' => (float) ($damage['dealt'] ?? 0),
                    'taken' => (float) ($damage['taken'] ?? 0),
                ])
                ->all(),
            'sides_last_30_days' => [
                'aggressor' => (int) ($sides['Aggressor'] ?? 0),
                'defender' => (int) ($sides['Defender'] ?? 0),
            ],
            'wars' => WarResource::collection($warService->getActiveWars())->resolve($request),
        ]);
    }
}
