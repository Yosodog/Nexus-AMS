<?php

namespace App\Services;

use App\Models\CityGrant;
use Illuminate\Support\Facades\Log;

/**
 * Staff management of single city grants, shared by the admin page and the public API.
 * Range creation and bulk edits live in CityGrantTierService.
 */
class CityGrantProgramService
{
    private const AUDITED_FIELDS = ['city_number', 'grant_amount', 'enabled', 'description', 'requirements'];

    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly GrantRequirementService $grantRequirementService,
        private readonly CityGrantTierService $cityGrantTierService,
    ) {}

    /**
     * Normalize the stored requirements for display and attach a plain-language summary.
     */
    public function inspectForStaff(CityGrant $grant): CityGrant
    {
        $inspection = $this->grantRequirementService->inspect($grant->requirements);

        if ($inspection['errors'] !== []) {
            Log::warning('City grant has malformed stored requirements.', [
                'city_grant_id' => $grant->id,
                'city_number' => $grant->city_number,
                'errors' => $inspection['errors'],
            ]);
        }

        $grant->requirements = $inspection['normalized'];
        $grant->setAttribute(
            'requirement_summary',
            $inspection['errors'] === []
                ? $this->grantRequirementService->summarize($inspection['normalized'])
                : ['Stored city grant requirements are invalid and must be re-saved.']
        );

        return $grant;
    }

    /**
     * @param  array<string, mixed>  $validated  Output of StoreCityGrantRequest.
     */
    public function create(array $validated): CityGrant
    {
        $cityGrant = CityGrant::create($this->attributes($validated));

        $this->auditLogger->success(
            category: 'grants',
            action: 'city_grant_created',
            subject: $cityGrant,
            context: [
                'data' => $cityGrant->only(self::AUDITED_FIELDS),
            ],
            message: 'City grant created.'
        );

        return $cityGrant;
    }

    /**
     * @param  array<string, mixed>  $validated  Output of UpdateCityGrantRequest.
     */
    public function update(CityGrant $cityGrant, array $validated): CityGrant
    {
        $before = $cityGrant->only(self::AUDITED_FIELDS);

        $cityGrant->update($this->attributes($validated));

        $after = $cityGrant->fresh()->only(self::AUDITED_FIELDS);
        $changes = $this->cityGrantTierService->changes($before, $after);

        $this->auditLogger->recordAfterCommit(
            category: 'grants',
            action: 'city_grant_updated',
            outcome: 'success',
            severity: 'warning',
            subject: $cityGrant,
            context: [
                'changes' => $changes,
            ],
            message: 'City grant updated.'
        );

        return $cityGrant;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{city_number: mixed, grant_amount: mixed, enabled: mixed, description: string, requirements: array<string, mixed>|null}
     */
    private function attributes(array $validated): array
    {
        return [
            'city_number' => $validated['city_number'],
            'grant_amount' => $validated['grant_amount'],
            'enabled' => $validated['enabled'],
            'description' => $validated['description'] ?? '',
            'requirements' => $this->grantRequirementService->normalize($validated['requirements'] ?? null),
        ];
    }
}
