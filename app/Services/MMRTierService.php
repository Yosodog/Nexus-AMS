<?php

namespace App\Services;

use App\Http\Requests\Admin\UpdateAllMMRTiersRequest;
use App\Models\MMRTier;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Staff management of MMR tiers and resource weights, shared by the admin page and the public API.
 */
class MMRTierService
{
    public function __construct(
        private readonly MMRService $mmrService,
        private readonly AuditLogger $auditLogger,
        private readonly AllianceMembershipService $membershipService,
    ) {}

    /**
     * Alliance members that have a sign-in to measure against the tiers.
     *
     * @return Collection<int, Nation>
     */
    public function memberNations(): Collection
    {
        return Nation::with('latestSignIn')
            ->whereIn('alliance_id', $this->membershipService->getAllianceIds())
            ->get()
            ->filter(fn ($nation) => $nation->latestSignIn);
    }

    /**
     * MMR evaluation of each nation's latest sign-in, keyed by nation ID.
     *
     * @param  Collection<int, Nation>  $nations
     * @return SupportCollection<int, array<int|string, mixed>>
     */
    public function evaluations(Collection $nations): SupportCollection
    {
        return $nations->mapWithKeys(function ($nation) {
            return [$nation->id => $this->mmrService->evaluate($nation, $nation->latestSignIn)];
        });
    }

    /**
     * Create a tier for a city count with every requirement at zero.
     */
    public function create(int|string $cityCount): MMRTier
    {
        return MMRTier::create(
            array_merge(
                ['city_count' => $cityCount],
                array_fill_keys(UpdateAllMMRTiersRequest::FIELDS, 0)
            )
        );
    }

    /**
     * Delete a tier. The fallback tier for city count 0 is protected.
     *
     * @return bool False when the tier does not exist or is the protected fallback tier.
     */
    public function delete(int $tierId): bool
    {
        $tier = MMRTier::find($tierId);

        if (! $tier || $tier->city_count === 0) {
            return false;
        }

        $tier->delete();

        return true;
    }

    /**
     * Replace the requirements of every submitted tier. A field left out of a tier is set to zero.
     *
     * @param  array<int|string, array<string, mixed>>  $tiers  Keyed by tier ID, as validated by UpdateAllMMRTiersRequest.
     */
    public function updateAll(array $tiers): void
    {
        DB::transaction(function () use ($tiers): void {
            foreach ($tiers as $id => $data) {
                $tier = MMRTier::query()->findOrFail((int) $id);
                $update = [];

                foreach (UpdateAllMMRTiersRequest::FIELDS as $field) {
                    $update[$field] = (int) ($data[$field] ?? 0);
                }

                $tier->update($update);
            }
        });
    }

    /**
     * Validate and store the resource weights. Every resource needs a weight and they must total 100.
     *
     * @param  mixed  $input  The submitted `weights` value, keyed by resource.
     * @return array<string, float> The stored weights.
     *
     * @throws ValidationException
     */
    public function updateWeights(mixed $input): array
    {
        $previousWeights = SettingService::getMMRResourceWeights();
        $weights = [];

        foreach ($this->mmrService->getResourceFields() as $resource) {
            $value = is_array($input) ? ($input[$resource] ?? null) : null;

            if (! is_numeric($value) || $value < 0) {
                throw ValidationException::withMessages([
                    "weights.{$resource}" => 'Weight must be a non-negative number.',
                ]);
            }

            $weights[$resource] = round((float) $value, 2);
        }

        $total = array_sum($weights);

        if (abs($total - 100) > 0.01) {
            throw ValidationException::withMessages([
                'weights' => 'Weights must add up to 100%. Current total: '.number_format($total, 2).'%.',
            ]);
        }

        SettingService::setMMRResourceWeights($weights);

        $this->auditLogger->success(
            category: 'settings',
            action: 'mmr_resource_weights_updated',
            context: [
                'changes' => [
                    'weights' => [
                        'from' => $previousWeights,
                        'to' => $weights,
                    ],
                ],
            ],
            message: 'MMR resource weights updated.'
        );

        return $weights;
    }
}
