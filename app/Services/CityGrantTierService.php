<?php

namespace App\Services;

use App\Models\CityGrant;
use Illuminate\Support\Facades\DB;

class CityGrantTierService
{
    /**
     * Fields that can be changed on several city grants at once. City number is excluded because it must stay unique.
     *
     * @var array<int, string>
     */
    public const BULK_EDITABLE_FIELDS = ['grant_amount', 'enabled', 'description', 'requirements'];

    private const AUDITED_FIELDS = ['city_number', ...self::BULK_EDITABLE_FIELDS];

    public function __construct(private readonly AuditLogger $auditLogger) {}

    /**
     * Create one city grant per city in the range, leaving cities that already have a grant untouched.
     *
     * The locking read serializes overlapping submissions because city_number has no unique index.
     *
     * @param  array{grant_amount: int, enabled: bool, description: string, requirements: array<string, mixed>|null}  $attributes
     * @return array{created: array<int, int>, skipped: array<int, int>}
     */
    public function createRange(int $cityFrom, int $cityTo, array $attributes): array
    {
        return DB::transaction(function () use ($cityFrom, $cityTo, $attributes): array {
            $skipped = CityGrant::query()
                ->whereBetween('city_number', [$cityFrom, $cityTo])
                ->lockForUpdate()
                ->pluck('city_number')
                ->map(fn (mixed $cityNumber): int => (int) $cityNumber)
                ->unique()
                ->sort()
                ->values()
                ->all();

            $created = array_values(array_diff(range($cityFrom, $cityTo), $skipped));

            foreach ($created as $cityNumber) {
                $cityGrant = CityGrant::query()->create(['city_number' => $cityNumber, ...$attributes]);

                $this->auditLogger->recordAfterCommit(
                    category: 'grants',
                    action: 'city_grant_created',
                    subject: $cityGrant,
                    context: [
                        'bulk' => true,
                        'data' => $cityGrant->only(self::AUDITED_FIELDS),
                    ],
                    message: 'City grant created.'
                );
            }

            return ['created' => $created, 'skipped' => $skipped];
        }, attempts: 3);
    }

    /**
     * Apply the same values to several city grants and audit each grant that actually changed.
     *
     * @param  array<int, int>  $grantIds
     * @param  array<string, mixed>  $attributes
     * @return int The number of city grants that changed.
     */
    public function updateMany(array $grantIds, array $attributes): int
    {
        return DB::transaction(function () use ($grantIds, $attributes): int {
            $updatedCount = 0;
            $grants = CityGrant::query()
                ->whereKey($grantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($grants as $grant) {
                $before = $grant->only(self::AUDITED_FIELDS);
                $grant->fill($attributes);
                $changes = $this->changes($before, $grant->only(self::AUDITED_FIELDS));

                if ($changes === []) {
                    continue;
                }

                $grant->save();
                $updatedCount++;

                $this->auditLogger->recordAfterCommit(
                    category: 'grants',
                    action: 'city_grant_updated',
                    severity: 'warning',
                    subject: $grant,
                    context: [
                        'bulk' => true,
                        'changes' => $changes,
                    ],
                    message: 'City grant updated.'
                );
            }

            return $updatedCount;
        }, attempts: 3);
    }

    /**
     * Compare two snapshots of city grant fields.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function changes(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $beforeValue = $before[$field] ?? null;
            $valuesDiffer = is_array($beforeValue) || is_array($value)
                ? $beforeValue != $value
                : (string) $beforeValue !== (string) $value;

            if ($valuesDiffer) {
                $changes[$field] = [
                    'from' => $beforeValue,
                    'to' => $value,
                ];
            }
        }

        return $changes;
    }
}
