<?php

namespace App\Services;

use App\Models\DirectDepositEnrollment;
use App\Models\Offshore;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Collection;

/**
 * Centralizes the definition of "our alliance" by combining the primary
 * alliance configured in the environment with enabled offshores and any
 * offshore alliances still completing Direct Deposit disenrollment.
 *
 * This allows us to treat offshores as first-class members everywhere in the
 * application without scattering additional queries or environment lookups.
 */
class AllianceMembershipService
{
    private const CACHE_KEY = 'alliances:membership:ids';

    public function __construct(private readonly Repository $cache) {}

    /**
     * Return all alliance IDs that should be considered part of our umbrella.
     *
     * @return Collection<int, int> A unique list of alliance IDs.
     */
    public function getAllianceIds(): Collection
    {
        $ids = $this->cache->rememberForever(self::CACHE_KEY, function (): array {
            return $this->resolveAllianceIds();
        });

        return collect($ids);
    }

    /**
     * Every alliance that is ours, including offshores that are switched off in Nexus.
     *
     * Use this to decide who has left. Switching an offshore off removes it from getAllianceIds()
     * but does not mean its nations left.
     *
     * @return Collection<int, int>
     */
    public function getAllianceIdsWithDisabledOffshores(): Collection
    {
        return $this->getAllianceIds()
            ->merge(Offshore::query()->pluck('alliance_id')->filter()->map(fn ($id) => (int) $id))
            ->unique()
            ->values();
    }

    /**
     * Retrieve the configured primary alliance ID.
     */
    public function getPrimaryAllianceId(): int
    {
        return (int) config('services.pw.alliance_id', 0);
    }

    /**
     * Determine if the provided alliance ID belongs to our membership group.
     */
    public function contains(?int $allianceId): bool
    {
        if ($allianceId === null) {
            return false;
        }

        return $this->getAllianceIds()->contains((int) $allianceId);
    }

    /**
     * Force a refresh of the cached membership list after offshores change.
     */
    public function refresh(): Collection
    {
        $ids = $this->resolveAllianceIds();

        $this->cache->forever(self::CACHE_KEY, $ids);

        return collect($ids);
    }

    /**
     * Clear the cached membership list so it can be lazily rebuilt.
     */
    public function clear(): void
    {
        $this->cache->forget(self::CACHE_KEY);
    }

    /**
     * Resolve the API credentials required to talk to the provided alliance.
     *
     * We centralize this lookup so any future changes to how we store
     * credentials (rotation, external vault, etc.) only have a single
     * integration point.
     *
     * @return array{api_key: string|null, mutation_key: string|null}|null
     */
    public function getCredentialsForAlliance(int $allianceId): ?array
    {
        $primaryAllianceId = $this->getPrimaryAllianceId();

        if ($allianceId === $primaryAllianceId) {
            $apiKey = config('services.pw.api_key');
            $mutationKey = config('services.pw.mutation_key');

            if (! is_string($apiKey) || $apiKey === '') {
                return null;
            }

            return [
                'api_key' => $apiKey,
                'mutation_key' => is_string($mutationKey) && $mutationKey !== '' ? $mutationKey : null,
            ];
        }

        $offshore = Offshore::query()
            ->enabled()
            ->where('alliance_id', $allianceId)
            ->first();

        if (! $offshore) {
            $offshore = DirectDepositEnrollment::query()
                ->where('alliance_id', $allianceId)
                ->whereNotNull('offshore_id')
                ->whereNotNull('disenrollment_requested_at')
                ->with('offshore')
                ->first()
                ?->offshore;
        }

        if (! $offshore) {
            return null;
        }

        $apiKey = $offshore->api_key_decrypted;

        if (! $apiKey) {
            return null;
        }

        return [
            'api_key' => $apiKey,
            'mutation_key' => $offshore->mutation_key_decrypted,
        ];
    }

    /**
     * Build the membership list by merging the primary alliance with enabled offshores.
     *
     * @return array<int, int>
     */
    protected function resolveAllianceIds(): array
    {
        $primaryAllianceId = $this->getPrimaryAllianceId();

        $offshoreIds = Offshore::query()
            ->enabled()
            ->pluck('alliance_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $pendingDirectDepositAllianceIds = DirectDepositEnrollment::query()
            ->whereNotNull('offshore_id')
            ->whereNotNull('disenrollment_requested_at')
            ->pluck('alliance_id')
            ->filter()
            ->map(fn ($id) => (int) $id);

        return collect([$primaryAllianceId])
            ->merge($offshoreIds)
            ->merge($pendingDirectDepositAllianceIds)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }
}
