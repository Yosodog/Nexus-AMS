<?php

namespace App\Services\Finance;

use App\Enums\LoanStatus;
use App\Exceptions\ManualDisbursementException;
use App\Models\Account;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Models\Loan;
use App\Models\ManualDisbursement;
use App\Models\Nation;
use App\Models\User;
use App\Models\WarAidRequest;
use App\Services\AuditLogger;
use App\Services\CityCostService;
use App\Services\CityGrantService;
use App\Services\GrantService;
use App\Services\LoanService;
use App\Services\PWHelperService;
use App\Services\WarAidService;
use BackedEnum;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Sends a grant, city grant, loan or war aid straight to a member account, skipping the
 * request queue. The admin pages and the public API both call this class, so the permission
 * checks, the strict self-disbursement ban, the idempotency record and the audit trail are shared.
 *
 * Every method returns `[workflow record, created]`; `created` is false when the idempotency key
 * matched a disbursement that was already sent and nothing was paid again.
 */
class ManualDisbursementService
{
    public function __construct(
        private readonly LoanService $loanService,
        private readonly WarAidService $warAidService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{grant_id: int|string, nation_id: int|string, account_id: int|string, idempotency_key: string}  $data
     * @return array{0: GrantApplication, 1: bool, 2: Grants}
     *
     * @throws AuthorizationException
     * @throws ManualDisbursementException when the grant could not be sent
     */
    public function sendGrant(?User $actor, array $data): array
    {
        $actor = $this->authorizeManualDisbursement($actor, 'manage-grants');

        $this->ensureNotSelfDisbursement(
            actor: $actor,
            nationId: (int) $data['nation_id'],
            context: 'send a grant to your own nation',
        );

        $grant = Grants::findOrFail($data['grant_id']);
        $nation = Nation::findOrFail($data['nation_id']);
        $account = $this->validateAccountForNation((int) $data['account_id'], $nation);

        try {
            /** @var GrantApplication $application */
            [$application, $created] = $this->executeOnce(
                $actor,
                (string) $data['idempotency_key'],
                ManualDisbursement::TYPE_GRANT,
                function () use ($account, $grant, $nation): GrantApplication {
                    $application = GrantService::createApplication($grant, $nation->id, $account->id);

                    GrantService::approveGrant($application);

                    return $application->refresh();
                }
            );
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            throw new ManualDisbursementException($details ?: 'Unable to send this grant manually.', previous: $exception);
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? '') === '23000') {
                throw new ManualDisbursementException('This nation already has a pending application for that grant.', previous: $exception);
            }

            throw $exception;
        }

        if ($created) {
            $this->auditLogger->recordAfterCommit(
                category: 'grants',
                action: 'grant_disbursed_manual',
                outcome: 'success',
                severity: 'warning',
                subject: $application,
                context: [
                    'related' => [
                        ['type' => 'Grant', 'id' => (string) $grant->id, 'role' => 'grant'],
                        ['type' => 'Account', 'id' => (string) $account->id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $nation->id,
                    ],
                ],
                message: 'Grant disbursed manually.'
            );
        }

        return [$application, $created, $grant];
    }

    /**
     * @param  array{city_grant_id: int|string, nation_id: int|string, account_id: int|string, city_number?: int|string|null, grant_amount?: int|string|null, idempotency_key: string}  $data
     * @return array{0: CityGrantRequest, 1: bool}
     *
     * @throws AuthorizationException
     * @throws ManualDisbursementException when the city grant could not be sent
     */
    public function sendCityGrant(?User $actor, array $data): array
    {
        $actor = $this->authorizeManualDisbursement($actor, 'manage-city-grants');

        $this->ensureNotSelfDisbursement(
            actor: $actor,
            nationId: (int) $data['nation_id'],
            context: 'send a city grant to your own nation',
        );

        $cityGrant = CityGrant::findOrFail($data['city_grant_id']);
        $nation = Nation::findOrFail($data['nation_id']);
        $account = $this->validateAccountForNation((int) $data['account_id'], $nation);

        $cityCostService = app(CityCostService::class);
        $cityNumber = (int) ($data['city_number'] ?? $cityGrant->city_number);
        $grantAmount = $data['grant_amount']
            ?? $cityCostService->calculateGrantAmountForCity(
                $cityNumber,
                $cityGrant->grant_amount,
                $cityCostService->grantRequiresBureauOfDomesticAffairs($cityGrant),
                $cityCostService->grantRequiresGovernmentSupportAgency($cityGrant)
            );

        if ($grantAmount === null) {
            throw new ManualDisbursementException('Unable to calculate the city grant amount right now. Please try again later.');
        }

        try {
            /** @var CityGrantRequest $grantRequest */
            [$grantRequest, $created] = $this->executeOnce(
                $actor,
                (string) $data['idempotency_key'],
                ManualDisbursement::TYPE_CITY_GRANT,
                function () use ($account, $cityNumber, $grantAmount, $nation): CityGrantRequest {
                    $grantRequest = CityGrantRequest::create([
                        'city_number' => $cityNumber,
                        'grant_amount' => (int) round($grantAmount),
                        'nation_id' => $nation->id,
                        'account_id' => $account->id,
                        'status' => 'pending',
                        'pending_key' => 1,
                    ]);

                    CityGrantService::approveGrant($grantRequest);

                    return $grantRequest->refresh();
                }
            );
        } catch (ValidationException $exception) {
            $details = collect($exception->errors())->flatten()->implode(' ');

            throw new ManualDisbursementException($details ?: 'Unable to send this city grant manually.', previous: $exception);
        } catch (QueryException $exception) {
            if ((string) ($exception->errorInfo[0] ?? '') === '23000') {
                throw new ManualDisbursementException('This nation already has a pending city grant request.', previous: $exception);
            }

            throw $exception;
        }

        if ($created) {
            $this->auditLogger->recordAfterCommit(
                category: 'grants',
                action: 'city_grant_disbursed_manual',
                outcome: 'success',
                severity: 'warning',
                subject: $grantRequest,
                context: [
                    'related' => [
                        ['type' => 'CityGrant', 'id' => (string) $cityGrant->id, 'role' => 'grant'],
                        ['type' => 'Account', 'id' => (string) $account->id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $nation->id,
                        'city_number' => $grantRequest->city_number,
                        'grant_amount' => $grantRequest->grant_amount,
                    ],
                ],
                message: 'City grant disbursed manually.'
            );
        }

        return [$grantRequest, $created];
    }

    /**
     * @param  array{nation_id: int|string, account_id: int|string, amount: int|float|string, interest_rate: int|float|string, term_weeks: int|string, idempotency_key: string}  $data
     * @return array{0: Loan, 1: bool}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function sendLoan(?User $actor, array $data): array
    {
        $actor = $this->authorizeManualDisbursement($actor, 'manage-loans');

        $this->ensureNotSelfDisbursement(
            actor: $actor,
            nationId: (int) $data['nation_id'],
            context: 'approve or send a loan to your own nation',
        );

        $nation = Nation::findOrFail($data['nation_id']);
        $account = $this->validateAccountForNation((int) $data['account_id'], $nation);

        /** @var Loan $loan */
        [$loan, $created] = $this->executeOnce(
            $actor,
            (string) $data['idempotency_key'],
            ManualDisbursement::TYPE_LOAN,
            function () use ($account, $data, $nation): Loan {
                $loan = Loan::create([
                    'nation_id' => $nation->id,
                    'account_id' => $account->id,
                    'amount' => $data['amount'],
                    'remaining_balance' => $data['amount'],
                    'interest_rate' => $data['interest_rate'],
                    'term_weeks' => $data['term_weeks'],
                    'status' => LoanStatus::Pending,
                    'pending_key' => 1,
                ]);

                return $this->loanService->approveLoan(
                    $loan,
                    (float) $data['amount'],
                    (float) $data['interest_rate'],
                    (int) $data['term_weeks']
                );
            }
        );

        if ($created) {
            $this->auditLogger->recordAfterCommit(
                category: 'loans',
                action: 'loan_disbursed_manual',
                outcome: 'success',
                severity: 'warning',
                subject: $loan,
                context: [
                    'related' => [
                        ['type' => 'Account', 'id' => (string) $account->id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $nation->id,
                        'amount' => $data['amount'],
                        'interest_rate' => $data['interest_rate'],
                        'term_weeks' => $data['term_weeks'],
                    ],
                ],
                message: 'Loan disbursed manually.'
            );
        }

        return [$loan, $created];
    }

    /**
     * @param  array<string, mixed>  $data  nation_id, account_id, idempotency_key, an optional note and one optional whole amount per resource
     * @return array{0: WarAidRequest, 1: bool}
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function sendWarAid(?User $actor, array $data): array
    {
        $actor = $this->authorizeManualDisbursement($actor, 'manage-war-aid');

        $this->ensureNotSelfDisbursement(
            actor: $actor,
            nationId: (int) $data['nation_id'],
            context: 'send war aid to your own nation',
        );

        $resources = collect(PWHelperService::resources())
            ->mapWithKeys(fn ($resource) => [$resource => (int) ($data[$resource] ?? 0)])
            ->all();

        if (array_sum($resources) === 0) {
            throw ValidationException::withMessages([
                'money' => 'Provide at least one resource to send.',
            ]);
        }

        $nation = Nation::findOrFail($data['nation_id']);
        $account = $this->validateAccountForNation((int) $data['account_id'], $nation);
        $note = $data['note'] ?? 'Manual war aid disbursement';

        /** @var WarAidRequest $aidRequest */
        [$aidRequest, $created] = $this->executeOnce(
            $actor,
            (string) $data['idempotency_key'],
            ManualDisbursement::TYPE_WAR_AID,
            function () use ($account, $nation, $note, $resources): WarAidRequest {
                $aidRequest = WarAidRequest::create([
                    'nation_id' => $nation->id,
                    'account_id' => $account->id,
                    'note' => $note,
                    'status' => 'pending',
                    'pending_key' => 1,
                    ...$resources,
                ]);

                $this->warAidService->approveAidRequest($aidRequest, [
                    ...$resources,
                    'note' => $note,
                ]);

                return $aidRequest->refresh();
            }
        );

        if ($created) {
            $this->auditLogger->recordAfterCommit(
                category: 'war_aid',
                action: 'war_aid_disbursed_manual',
                outcome: 'success',
                severity: 'warning',
                subject: $aidRequest,
                context: [
                    'related' => [
                        ['type' => 'Account', 'id' => (string) $account->id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $nation->id,
                        'resources' => $resources,
                        'note' => $note,
                    ],
                ],
                message: 'War aid disbursed manually.'
            );
        }

        return [$aidRequest, $created];
    }

    /**
     * Manual disbursements need an administrator who holds both the manual-disbursement
     * permission and the permission for the workflow being bypassed.
     *
     * @throws AuthorizationException
     */
    private function authorizeManualDisbursement(?User $actor, string $workflowPermission): User
    {
        if (! $actor instanceof User || ! (bool) $actor->is_admin) {
            throw new AuthorizationException('Manual disbursements require administrator access.');
        }

        Gate::forUser($actor)->authorize('manage-manual-disbursements');
        Gate::forUser($actor)->authorize($workflowPermission);

        return $actor;
    }

    /**
     * Staff can never send a manual disbursement to their own nation. Unlike other
     * self-restrictions, `bypass-self-restrictions` does not lift this one.
     *
     * @throws AuthorizationException
     */
    private function ensureNotSelfDisbursement(User $actor, int $nationId, string $context): void
    {
        if ($actor->nation_id !== null && (int) $actor->nation_id === $nationId) {
            throw new AuthorizationException('You cannot '.$context.'.');
        }
    }

    /**
     * @template TWorkflow of Model
     *
     * @param  Closure(): TWorkflow  $disburse
     * @return array{0: TWorkflow, 1: bool}
     */
    private function executeOnce(User $actor, string $idempotencyKey, string $type, Closure $disburse): array
    {
        $actorId = (int) $actor->id;
        $existing = ManualDisbursement::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            return [$this->resolveExistingDisbursement($existing, $type, $actorId), false];
        }

        try {
            return DB::transaction(function () use ($actorId, $disburse, $idempotencyKey, $type): array {
                $existing = ManualDisbursement::query()
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existing) {
                    return [$this->resolveExistingDisbursement($existing, $type, $actorId), false];
                }

                $record = ManualDisbursement::query()->create([
                    'idempotency_key' => $idempotencyKey,
                    'type' => $type,
                    'created_by' => $actorId,
                ]);

                $workflow = $disburse();
                $workflow->refresh();

                $workflowStatus = $workflow->getAttribute('status');

                if (($workflowStatus instanceof BackedEnum ? $workflowStatus->value : $workflowStatus) !== 'approved') {
                    throw ValidationException::withMessages([
                        'idempotency_key' => 'The manual disbursement was not approved.',
                    ]);
                }

                $record->update([
                    'workflow_id' => $workflow->getKey(),
                ]);

                return [$workflow, true];
            }, attempts: 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = ManualDisbursement::query()
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if (! $existing) {
                throw $exception;
            }

            return [$this->resolveExistingDisbursement($existing, $type, $actorId), false];
        }
    }

    private function resolveExistingDisbursement(
        ManualDisbursement $record,
        string $type,
        int $actorId
    ): Model {
        if ($record->type !== $type || $record->created_by !== $actorId) {
            throw ValidationException::withMessages([
                'idempotency_key' => 'This request identifier was already used for another manual disbursement.',
            ]);
        }

        if ($record->workflow_id === null) {
            throw new LogicException('Completed manual disbursement is missing its workflow record.');
        }

        $modelClass = match ($type) {
            ManualDisbursement::TYPE_GRANT => GrantApplication::class,
            ManualDisbursement::TYPE_CITY_GRANT => CityGrantRequest::class,
            ManualDisbursement::TYPE_LOAN => Loan::class,
            ManualDisbursement::TYPE_WAR_AID => WarAidRequest::class,
            default => throw new LogicException("Unsupported manual disbursement type [{$type}]."),
        };

        return $modelClass::query()->findOrFail($record->workflow_id);
    }

    private function validateAccountForNation(int $accountId, Nation $nation): Account
    {
        $account = Account::where('id', $accountId)
            ->where('nation_id', $nation->id)
            ->first();

        if (! $account) {
            throw ValidationException::withMessages([
                'account_id' => 'Selected account does not belong to that nation.',
            ]);
        }

        return $account;
    }
}
