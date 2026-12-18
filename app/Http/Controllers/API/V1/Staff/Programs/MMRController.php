<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\StoreMMRTierRequest;
use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Http\Resources\API\V1\Staff\Programs\MMRTierResource;
use App\Models\MMRTier;
use App\Models\Nation;
use App\Services\MMRService;
use App\Services\MMRTierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MMR tiers, resource weights and member compliance. Writes go through MMRTierService,
 * the same code the admin page uses.
 */
class MMRController extends ApiController
{
    public function __construct(
        private readonly MMRService $mmrService,
        private readonly MMRTierService $tiers,
    ) {}

    public function index(): JsonResponse
    {
        $nations = $this->tiers->memberNations();
        $evaluations = $this->tiers->evaluations($nations);

        return $this->ok([
            'tiers' => $this->tierList(),
            'weights' => $this->weights(),
            'members' => $nations->map(fn (Nation $nation): array => $this->memberRow($nation, $evaluations[$nation->id] ?? []))->values()->all(),
        ]);
    }

    public function storeTier(StoreMMRTierRequest $request): JsonResponse
    {
        $tier = $this->tiers->create($request->validated()['city_count']);

        return $this->created((new MMRTierResource($tier->refresh()))->resolve());
    }

    public function destroyTier(Request $request): JsonResponse
    {
        if (! $this->tiers->delete((int) $request->input('tier_id'))) {
            return $this->fail('Invalid or protected tier.', 'invalid_tier');
        }

        return $this->ok(['tiers' => $this->tierList()]);
    }

    public function updateTiers(UpdateAllMMRTiersRequest $request): JsonResponse
    {
        $this->tiers->updateAll($request->validated()['tiers']);

        return $this->ok(['tiers' => $this->tierList()]);
    }

    public function updateWeights(Request $request): JsonResponse
    {
        $this->tiers->updateWeights($request->input('weights'));

        return $this->ok(['weights' => $this->weights()]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tierList(): array
    {
        return MMRTierResource::collection(MMRTier::orderBy('city_count')->get())->resolve();
    }

    /**
     * @return array<string, float>
     */
    private function weights(): array
    {
        return array_map(floatval(...), $this->mmrService->getResourceWeights());
    }

    /**
     * @param  array<int|string, mixed>  $evaluation
     * @return array<string, mixed>
     */
    private function memberRow(Nation $nation, array $evaluation): array
    {
        $tier = $evaluation['tier'] ?? null;

        return [
            'nation_id' => (int) $nation->id,
            'leader_name' => $nation->leader_name,
            'nation_name' => $nation->nation_name,
            'num_cities' => (int) $nation->num_cities,
            'tier_city_count' => $tier instanceof MMRTier ? (int) $tier->city_count : null,
            'mmr_score' => (float) ($evaluation['mmr_score'] ?? 0),
            'meets_unit_requirements' => (bool) ($evaluation['meets_unit_requirements'] ?? false),
            'meets_resource_requirements' => (bool) ($evaluation['meets_resource_requirements'] ?? false),
            'resources' => collect((array) ($evaluation['resource_breakdown'] ?? []))
                ->map(fn (array $resource): array => [
                    'required' => (float) ($resource['required'] ?? 0),
                    'have' => (float) ($resource['have'] ?? 0),
                    'met' => (bool) ($resource['met'] ?? false),
                ])
                ->all(),
            'signed_in_at' => $nation->latestSignIn?->created_at?->toIso8601String(),
        ];
    }
}
