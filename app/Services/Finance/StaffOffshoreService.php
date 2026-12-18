<?php

namespace App\Services\Finance;

use App\Events\OffshoreCacheInvalidated;
use App\Exceptions\OffshoreTransferException;
use App\Models\Offshore;
use App\Models\OffshoreTransfer;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use App\Services\OffshoreTransferService;
use App\Services\PWHelperService;

/**
 * Staff operations on the main bank and the offshores: balance refreshes, manual transfers
 * and main bank sweeps. The admin pages and the public API both call this class.
 */
class StaffOffshoreService
{
    public function __construct(
        private readonly OffshoreService $offshoreService,
        private readonly OffshoreTransferService $transferService,
        private readonly MainBankService $mainBankService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Read an offshore's live balances from the game and cache them.
     *
     * @return array<string, float> empty when the game returned nothing usable
     */
    public function refreshOffshore(Offshore $offshore): array
    {
        $balances = $this->offshoreService->refreshBalances($offshore, true);

        event(new OffshoreCacheInvalidated($offshore->id, 'refresh'));

        $this->auditLogger->success(
            category: 'offshore',
            action: 'offshore_balances_refreshed',
            subject: $offshore,
            context: [
                'data' => [
                    'balances' => $balances,
                ],
            ],
            message: 'Offshore balances refreshed.'
        );

        return $balances;
    }

    /**
     * Read the main bank's live balances from the game and cache them.
     *
     * @return array<string, float> empty when the game returned nothing usable
     */
    public function refreshMainBank(): array
    {
        $balances = $this->mainBankService->refreshBalances();

        $this->auditLogger->success(
            category: 'offshore',
            action: 'main_bank_balances_refreshed',
            context: [
                'data' => [
                    'balances' => $balances,
                ],
            ],
            message: 'Main bank balances refreshed.'
        );

        return $balances;
    }

    /**
     * Move resources between the main bank and one offshore.
     *
     * @param  array<string, float>  $resources  positive amounts keyed by resource
     * @return array{transfer: OffshoreTransfer, replayed: bool} `replayed` is true when the idempotency key
     *                                                           matched a transfer that already completed
     *
     * @throws OffshoreTransferException when the transfer was refused, failed or needs reconciliation
     */
    public function manualTransfer(
        string $sourceType,
        ?int $sourceOffshoreId,
        string $destinationType,
        ?int $destinationOffshoreId,
        array $resources,
        User $user,
        ?string $note,
        ?string $idempotencyKey = null,
    ): array {
        $source = null;
        $destination = null;

        if ($sourceType === OffshoreTransfer::TYPE_OFFSHORE) {
            $source = Offshore::findOrFail((int) $sourceOffshoreId);
        }

        if ($destinationType === OffshoreTransfer::TYPE_OFFSHORE) {
            $destination = Offshore::findOrFail((int) $destinationOffshoreId);
        }

        $replayed = $this->idempotencyKeyAlreadyUsed($idempotencyKey);

        $transfer = $this->transferService->transfer(
            $sourceType,
            $source,
            $destinationType,
            $destination,
            $resources,
            $user,
            $note,
            $idempotencyKey,
        );

        if ($replayed) {
            return ['transfer' => $transfer, 'replayed' => true];
        }

        $this->auditLogger->recordAfterCommit(
            category: 'offshore',
            action: 'offshore_transfer_manual',
            outcome: 'success',
            severity: 'warning',
            subject: $transfer,
            context: [
                'data' => [
                    'source_type' => $sourceType,
                    'source_offshore_id' => $source?->id,
                    'destination_type' => $destinationType,
                    'destination_offshore_id' => $destination?->id,
                    'resources' => $resources,
                    'note' => $note,
                ],
            ],
            message: 'Manual offshore transfer dispatched.'
        );

        return ['transfer' => $transfer, 'replayed' => false];
    }

    /**
     * Send everything in the main bank to one offshore.
     *
     * @return array{transfer: OffshoreTransfer|null, replayed: bool} `transfer` is null when the main bank was
     *                                                                already empty and nothing was sent
     *
     * @throws OffshoreTransferException when the transfer was refused, failed or needs reconciliation
     */
    public function sweepMainBank(Offshore $offshore, User $user, ?string $idempotencyKey = null): array
    {
        if ($this->idempotencyKeyAlreadyUsed($idempotencyKey)) {
            return [
                'transfer' => $this->transferService->transfer(
                    OffshoreTransfer::TYPE_MAIN,
                    null,
                    OffshoreTransfer::TYPE_OFFSHORE,
                    $offshore,
                    [],
                    $user,
                    null,
                    $idempotencyKey,
                ),
                'replayed' => true,
            ];
        }

        $balances = $this->mainBankService->refreshBalances();

        $payload = collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource) => [
                $resource => (float) ($balances[$resource] ?? 0),
            ])
            ->filter(fn (float $amount) => $amount > 0)
            ->all();

        if (empty($payload)) {
            return ['transfer' => null, 'replayed' => false];
        }

        $transfer = $this->transferService->transfer(
            OffshoreTransfer::TYPE_MAIN,
            null,
            OffshoreTransfer::TYPE_OFFSHORE,
            $offshore,
            $payload,
            $user,
            sprintf('Main bank sweep into %s', $offshore->name),
            $idempotencyKey,
        );

        $this->mainBankService->refreshBalances();
        $this->offshoreService->refreshBalances($offshore, true);
        event(new OffshoreCacheInvalidated($offshore->id, 'main-bank-sweep'));

        $this->auditLogger->recordAfterCommit(
            category: 'offshore',
            action: 'main_bank_sweep',
            outcome: 'success',
            severity: 'warning',
            subject: $transfer,
            context: [
                'related' => [
                    ['type' => 'Offshore', 'id' => (string) $offshore->id, 'role' => 'destination'],
                ],
                'data' => [
                    'resources' => $payload,
                ],
            ],
            message: 'Main bank sweep dispatched.'
        );

        return ['transfer' => $transfer, 'replayed' => false];
    }

    /**
     * True when a transfer was already recorded for the key, so a retry must not reach the
     * bank again: OffshoreTransferService returns the completed transfer or demands reconciliation.
     */
    private function idempotencyKeyAlreadyUsed(?string $idempotencyKey): bool
    {
        return $idempotencyKey !== null
            && OffshoreTransfer::query()->where('idempotency_key', $idempotencyKey)->exists();
    }
}
