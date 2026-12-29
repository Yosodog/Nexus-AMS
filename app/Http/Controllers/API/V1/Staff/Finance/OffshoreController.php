<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Exceptions\OffshoreTransferException;
use App\Exceptions\OffshoreTransferReconciliationException;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Controllers\API\V1\Staff\Finance\Concerns\RespondsWithFinanceResults;
use App\Http\Requests\Admin\ManualOffshoreTransferRequest;
use App\Http\Resources\API\V1\Staff\Finance\OffshoreResource;
use App\Http\Resources\API\V1\Staff\Finance\OffshoreTransferResource;
use App\Models\Offshore;
use App\Models\OffshoreTransfer;
use App\Services\Finance\StaffAccountService;
use App\Services\Finance\StaffOffshoreService;
use App\Services\MainBankService;
use App\Services\OffshoreService;
use App\Services\PWHelperService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class OffshoreController extends ApiController
{
    use RespondsWithFinanceResults;

    public function __construct(
        private readonly StaffOffshoreService $staffOffshores,
        private readonly OffshoreService $offshoreService,
        private readonly MainBankService $mainBankService,
        private readonly StaffAccountService $accounts,
    ) {}

    /**
     * Every offshore with its cached balances, the main bank and the latest transfers.
     */
    public function index(): JsonResponse
    {
        $mainBank = $this->mainBankService->getCachedSnapshot();

        return $this->ok([
            'main_bank' => [
                'balances' => $this->balances($mainBank['balances'] ?? []),
                'balances_cached_at' => ($mainBank['cached_at'] ?? null)?->toIso8601String(),
            ],
            'offshores' => $this->offshoreService->all(includeDisabled: true)
                ->map(fn (Offshore $offshore): array => (new OffshoreResource($offshore))
                    ->withSnapshot($this->offshoreService->getCachedSnapshot($offshore))
                    ->resolve())
                ->values()
                ->all(),
            'recent_transfers' => OffshoreTransfer::with(['user', 'sourceOffshore', 'destinationOffshore'])
                ->latest()
                ->limit(15)
                ->get()
                ->map(fn (OffshoreTransfer $transfer): array => (new OffshoreTransferResource($transfer))->resolve())
                ->all(),
        ]);
    }

    public function refresh(Offshore $offshore): JsonResponse
    {
        return $this->refreshed($this->staffOffshores->refreshOffshore($offshore));
    }

    public function refreshMainBank(): JsonResponse
    {
        return $this->refreshed($this->staffOffshores->refreshMainBank());
    }

    /**
     * Move resources between the main bank and one offshore.
     */
    public function transfer(ManualOffshoreTransferRequest $request): JsonResponse
    {
        $idempotencyKey = $this->durableIdempotencyKey($request);

        try {
            $outcome = $this->staffOffshores->manualTransfer(
                $request->input('source_type'),
                $request->input('source_type') === OffshoreTransfer::TYPE_OFFSHORE
                    ? (int) $request->input('source_offshore_id')
                    : null,
                $request->input('destination_type'),
                $request->input('destination_type') === OffshoreTransfer::TYPE_OFFSHORE
                    ? (int) $request->input('destination_offshore_id')
                    : null,
                $request->validatedResources(),
                $this->apiUser($request),
                $request->input('note'),
                $idempotencyKey,
            );
        } catch (OffshoreTransferException $exception) {
            return $this->transferFailed($exception, $idempotencyKey);
        }

        return $this->transferResponse($outcome['transfer'], $outcome['replayed'], true);
    }

    /**
     * Send everything in the main bank to the offshore.
     */
    public function sweep(Request $request, Offshore $offshore): JsonResponse
    {
        $idempotencyKey = $this->durableIdempotencyKey($request);

        try {
            $outcome = $this->staffOffshores->sweepMainBank($offshore, $this->apiUser($request), $idempotencyKey);
        } catch (OffshoreTransferException $exception) {
            return $this->transferFailed($exception, $idempotencyKey);
        }

        if ($outcome['transfer'] === null) {
            return $this->ok([
                'swept' => false,
                'replayed' => false,
                'message' => 'Main bank is already empty—no transfer was dispatched.',
                'transfer' => null,
            ]);
        }

        return $this->transferResponse(
            $outcome['transfer'],
            $outcome['replayed'],
            $this->accounts->canViewAllianceLiquidity($this->apiUser($request)),
            ['swept' => true, 'message' => sprintf('Main bank sweep dispatched to %s.', $offshore->name)],
        );
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function transferResponse(OffshoreTransfer $transfer, bool $replayed, bool $showAmounts, array $extra = []): JsonResponse
    {
        $transfer->loadMissing(['user', 'sourceOffshore', 'destinationOffshore']);

        return $this->ok([
            ...$extra,
            'replayed' => $replayed,
            'transfer' => (new OffshoreTransferResource($transfer))->showAmounts($showAmounts)->resolve(),
        ], status: $replayed ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    /**
     * A transfer the game refused is a plain failure. One whose outcome is unknown is recorded
     * for manual reconciliation and must never be retried blindly.
     */
    private function transferFailed(OffshoreTransferException $exception, ?string $idempotencyKey): JsonResponse
    {
        $transfer = $exception instanceof OffshoreTransferReconciliationException
            ? $exception->transfer
            : ($idempotencyKey === null ? null : OffshoreTransfer::query()->where('idempotency_key', $idempotencyKey)->first());

        $extra = ['transfer_id' => $transfer?->id, 'transfer_status' => $transfer?->status];

        if ($exception instanceof OffshoreTransferReconciliationException
            && $transfer?->status === OffshoreTransfer::STATUS_FAILED) {
            return $this->fail(
                'This Idempotency-Key belongs to a transfer that already failed and moved nothing. Send a new Idempotency-Key to try again.',
                'transfer_failed',
                Response::HTTP_UNPROCESSABLE_ENTITY,
                $extra,
            );
        }

        if ($exception instanceof OffshoreTransferReconciliationException
            || $transfer?->status === OffshoreTransfer::STATUS_RECONCILIATION_REQUIRED) {
            return $this->fail(
                'The bank did not confirm this transfer. It was recorded for manual reconciliation and will not be sent again for this Idempotency-Key.',
                'reconciliation_required',
                Response::HTTP_CONFLICT,
                $extra,
            );
        }

        return $this->fail(
            'Transfer failed: '.$exception->getMessage(),
            'transfer_failed',
            Response::HTTP_UNPROCESSABLE_ENTITY,
            ['transfer_id' => $transfer?->id, 'transfer_status' => $transfer?->status],
        );
    }

    /**
     * @param  array<string, float>  $balances  empty when the game returned nothing usable
     */
    private function refreshed(array $balances): JsonResponse
    {
        return $this->ok([
            'refreshed' => $balances !== [],
            'balances' => $balances === [] ? null : $this->balances($balances),
        ]);
    }

    /**
     * @param  array<string, mixed>  $balances
     * @return array<string, float>
     */
    private function balances(array $balances): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($balances[$resource] ?? 0)])
            ->all();
    }
}
