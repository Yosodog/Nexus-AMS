<?php

namespace App\Services\Milcom;

use App\DataTransferObjects\AllianceFinanceData;
use App\Domain\Federation\Services\FederationOperationGuard;
use App\Events\AllianceExpenseOccurred;
use App\Models\Account;
use App\Models\AllianceFinanceEntry;
use App\Models\MilcomCounterReimbursement;
use App\Models\MilcomCounterReimbursementWar;
use App\Models\MilcomOperation;
use App\Models\User;
use App\Services\AccountService;
use App\Services\AuditLogger;
use App\Services\SelfApprovalGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pays members back for counter losses without ever paying the same loss twice.
 */
class CounterReimbursementService
{
    public function __construct(
        private readonly CounterLossService $losses,
        private readonly FederationOperationGuard $federationGuard,
        private readonly SelfApprovalGuard $selfApproval,
        private readonly MilcomEventRecorder $events,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Credit a member's account. Repeating an idempotency key returns the original payment,
     * which has wasRecentlyCreated set to false.
     *
     * @param  array{nation_id: int|string, account_id: int|string, gasoline: int|float|string, munitions: int|float|string, steel: int|float|string, aluminum: int|float|string, unit_loss_cost: int|float|string, infra_loss_cost: int|float|string, note?: string|null, idempotency_key: string}  $data
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function pay(
        MilcomOperation $operation,
        User $actor,
        array $data,
        ?string $ipAddress = null,
    ): MilcomCounterReimbursement {
        $nationId = (int) $data['nation_id'];
        $this->selfApproval->ensureNotSelf($nationId, null, 'record a counter reimbursement for your own nation');

        $amounts = collect([...CounterLossService::RESOURCES, 'unit_loss_cost', 'infra_loss_cost'])
            ->mapWithKeys(fn (string $field): array => [$field => round((float) $data[$field], 2)])
            ->all();

        if (array_sum($amounts) <= 0) {
            throw ValidationException::withMessages([
                'unit_loss_cost' => 'Enter a money amount or at least one resource amount.',
            ]);
        }

        $idempotencyKey = hash('sha256', implode('|', [$operation->id, $nationId, $data['idempotency_key']]));
        $note = trim((string) ($data['note'] ?? '')) ?: null;

        try {
            $payment = DB::transaction(fn (): MilcomCounterReimbursement => $this->record(
                $operation,
                $actor,
                $nationId,
                (int) $data['account_id'],
                $amounts,
                $note,
                $idempotencyKey,
                $ipAddress,
            ), attempts: 5);
        } catch (UniqueConstraintViolationException) {
            return $this->existingPayment($idempotencyKey) ?? throw ValidationException::withMessages([
                'nation_id' => 'Another reimbursement for these wars was saved at the same time. Review the remaining amounts and try again.',
            ]);
        }

        if ($payment->wasRecentlyCreated) {
            $this->announce($payment);
        }

        return $payment;
    }

    /**
     * @param  array<string, float>  $amounts
     */
    private function record(
        MilcomOperation $operation,
        User $actor,
        int $nationId,
        int $accountId,
        array $amounts,
        ?string $note,
        string $idempotencyKey,
        ?string $ipAddress,
    ): MilcomCounterReimbursement {
        $locked = MilcomOperation::query()->lockForUpdate()->findOrFail($operation->id);
        $existing = $this->existingPayment($idempotencyKey);

        if ($existing !== null) {
            return $existing;
        }

        $this->federationGuard->assertMutable($locked, 'counter_reimbursement');

        if (! $locked->acceptsReimbursements()) {
            throw ValidationException::withMessages([
                'operation' => 'Reimbursements open once the counter team has been approved.',
            ]);
        }

        $losses = $this->losses->forOperation($locked);
        $participant = $losses['participants']->get($nationId);

        if ($participant === null) {
            throw ValidationException::withMessages([
                'nation_id' => 'That member is not involved in this counter.',
            ]);
        }

        $account = Account::query()->whereKey($accountId)->where('nation_id', $nationId)->first();

        if ($account === null) {
            throw ValidationException::withMessages([
                'account_id' => 'The selected account does not belong to that member.',
            ]);
        }

        $this->assertWithinOutstanding($amounts, $participant);

        $resources = array_intersect_key($amounts, array_flip(CounterLossService::RESOURCES));
        $money = round($amounts['unit_loss_cost'] + $amounts['infra_loss_cost'], 2);
        $correlationId = (string) Str::uuid();
        $payment = MilcomCounterReimbursement::query()->create([
            'operation_id' => $locked->id,
            'nation_id' => $nationId,
            'payment_number' => $participant['last_payment_number'] + 1,
            'account_id' => $account->id,
            'reimbursed_by' => $actor->id,
            ...$amounts,
            'resources_cost' => $this->losses->valueOf($resources, $losses['prices']),
            'total_cost' => $money,
            'steel_price' => $participant['unit_prices']['steel'],
            'aluminum_price' => $participant['unit_prices']['aluminum'],
            'note' => $note,
            'meta' => [
                'loss_snapshot' => collect($participant)->except(['nation', 'accounts'])->all(),
                'prices' => $losses['prices'],
                'trade_price_as_of' => $losses['trade_price_as_of'],
                'correlation_id' => $correlationId,
            ],
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->claimWars($payment, $participant['war_ids']);

        $transaction = AccountService::adjustAccountBalance(
            $account,
            [
                'money' => $money,
                ...$resources,
                'note' => Str::limit(
                    "Counter reimbursement for {$locked->name} (#{$locked->id})".($note !== null ? " - {$note}" : ''),
                    255,
                    '',
                ),
            ],
            $actor->id,
            $ipAddress,
            [
                'correlation_id' => $correlationId,
                'milcom_operation_id' => $locked->id,
                'milcom_counter_reimbursement_id' => $payment->id,
                'nation_id' => $nationId,
                'amounts' => $amounts,
            ],
        );
        $payment->update(['manual_transaction_id' => $transaction->id]);

        $this->events->record(
            eventType: 'counter.reimbursement_paid',
            source: 'officer',
            operationId: $locked->id,
            objectiveId: $locked->objectives()->value('id'),
            actorUserId: $actor->id,
            payload: ['reimbursement_id' => $payment->id, 'nation_id' => $nationId, ...$amounts],
        );
        $this->audit($payment, $locked, $amounts, $correlationId);

        return $payment;
    }

    /**
     * The unique war_id column stops two counters from paying for the same war.
     *
     * @param  list<int>  $warIds
     */
    private function claimWars(MilcomCounterReimbursement $payment, array $warIds): void
    {
        $claimed = MilcomCounterReimbursementWar::query()
            ->where('operation_id', $payment->operation_id)
            ->whereIn('war_id', $warIds)
            ->pluck('war_id')
            ->all();

        $payment->wars()->createMany(array_map(
            static fn (int $warId): array => ['operation_id' => $payment->operation_id, 'war_id' => $warId],
            array_values(array_diff($warIds, $claimed)),
        ));
    }

    /**
     * @param  array<string, float>  $amounts
     * @param  array<string, mixed>  $participant
     *
     * @throws ValidationException
     */
    private function assertWithinOutstanding(array $amounts, array $participant): void
    {
        $limits = [
            ...$participant['outstanding_resources'],
            'unit_loss_cost' => $participant['outstanding_unit_loss_cost'],
            'infra_loss_cost' => $participant['outstanding_infra_loss_cost'],
        ];
        $labels = ['unit_loss_cost' => 'Military loss', 'infra_loss_cost' => 'Infrastructure loss'];
        $messages = [];

        foreach ($limits as $field => $limit) {
            if ($amounts[$field] > $limit) {
                $messages[$field] = sprintf(
                    '%s reimbursement cannot exceed the remaining %s%s.',
                    $labels[$field] ?? Str::headline($field),
                    isset($labels[$field]) ? '$' : '',
                    number_format($limit, 2),
                );
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    private function existingPayment(string $idempotencyKey): ?MilcomCounterReimbursement
    {
        return MilcomCounterReimbursement::query()->where('idempotency_key', $idempotencyKey)->first();
    }

    /**
     * @param  array<string, float>  $amounts
     */
    private function audit(
        MilcomCounterReimbursement $payment,
        MilcomOperation $operation,
        array $amounts,
        string $correlationId,
    ): void {
        $related = [
            ['type' => 'MilcomOperation', 'id' => (string) $operation->id, 'role' => 'counter'],
            ['type' => 'Nation', 'id' => (string) $payment->nation_id, 'role' => 'recipient'],
            ['type' => 'Account', 'id' => (string) $payment->account_id, 'role' => 'credited_account'],
        ];
        $data = [
            ...$amounts,
            'money_total' => $payment->total_cost,
            'resources_cost' => $payment->resources_cost,
            'correlation_id' => $correlationId,
        ];

        $this->audit->recordAfterCommit(
            category: 'milcom',
            action: 'counter_reimbursement_recorded',
            subject: $payment,
            context: ['related' => $related, 'data' => $data],
            message: 'Counter reimbursement recorded.',
        );
        $this->audit->recordAfterCommit(
            category: 'finance',
            action: 'counter_reimbursement_paid',
            subject: $payment->manualTransaction,
            context: [
                'related' => [
                    ['type' => 'MilcomCounterReimbursement', 'id' => (string) $payment->id, 'role' => 'reimbursement_record'],
                    ...$related,
                ],
                'data' => $data,
            ],
            message: 'Counter reimbursement paid into member account.',
        );
    }

    private function announce(MilcomCounterReimbursement $payment): void
    {
        event(new AllianceExpenseOccurred((new AllianceFinanceData(
            direction: AllianceFinanceEntry::DIRECTION_EXPENSE,
            category: 'counter_reimbursement',
            description: "Counter reimbursement for Nation #{$payment->nation_id} (Milcom counter #{$payment->operation_id})",
            date: now(),
            nationId: (int) $payment->nation_id,
            accountId: (int) $payment->account_id,
            source: $payment,
            money: $payment->total_cost,
            gasoline: $payment->gasoline,
            munitions: $payment->munitions,
            steel: $payment->steel,
            aluminum: $payment->aluminum,
            meta: [
                'milcom_operation_id' => $payment->operation_id,
                'milcom_counter_reimbursement_id' => $payment->id,
                'unit_loss_cost' => $payment->unit_loss_cost,
                'infra_loss_cost' => $payment->infra_loss_cost,
                'resources_cost' => $payment->resources_cost,
                'correlation_id' => $payment->meta['correlation_id'],
            ],
        ))->toArray()));
    }
}
