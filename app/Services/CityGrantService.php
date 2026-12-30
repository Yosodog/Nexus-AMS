<?php

namespace App\Services;

use App\DataTransferObjects\AllianceFinanceData;
use App\Enums\CityGrantFailureReason;
use App\Enums\GrantRepaymentProgram;
use App\Events\AllianceExpenseOccurred;
use App\Exceptions\CityGrantRequestException;
use App\Models\Account;
use App\Models\AllianceFinanceEntry;
use App\Models\CityGrant;
use App\Models\CityGrantRequest;
use App\Models\Nation;
use App\Notifications\CityGrantNotification;
use App\Services\GrantRepayments\GrantStayPolicy;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CityGrantService
{
    public static function findGrantWithCityNum(int $cityNum): CityGrant
    {
        $grant = CityGrant::where('city_number', $cityNum)
            ->where('enabled', true)
            ->first();

        if ($grant === null) {
            throw new CityGrantRequestException(
                CityGrantFailureReason::PolicyLimit,
                ['city_number' => $cityNum]
            );
        }

        return $grant;
    }

    public static function createRequest(CityGrant $grant, Nation $nation, int $accountId): CityGrantRequest
    {
        try {
            return DB::transaction(function () use ($grant, $nation, $accountId) {
                $nation = Nation::query()
                    ->lockForUpdate()
                    ->findOrFail($nation->id);

                self::validateEligibility($grant, $nation);

                $cityCostService = app(CityCostService::class);
                $grantAmount = $cityCostService->calculateGrantAmount($grant);

                if ($grantAmount === null) {
                    throw new CityGrantRequestException(CityGrantFailureReason::ExternalOutage);
                }

                $request = CityGrantRequest::create([
                    'city_number' => $grant->city_number,
                    'grant_amount' => (int) round($grantAmount),
                    'nation_id' => $nation->id,
                    'account_id' => $accountId,
                    'status' => 'pending',
                    'pending_key' => 1,
                ]);

                app(PendingRequestsService::class)->flushCache();

                app(AuditLogger::class)->recordAfterCommit(
                    category: 'grants',
                    action: 'city_grant_request_submitted',
                    outcome: 'success',
                    severity: 'info',
                    subject: $request,
                    context: [
                        'related' => [
                            ['type' => 'Account', 'id' => (string) $accountId, 'role' => 'account'],
                        ],
                        'data' => [
                            'nation_id' => $nation->id,
                            'city_number' => $request->city_number,
                            'grant_amount' => $request->grant_amount,
                        ],
                    ],
                    message: 'City grant request submitted.'
                );

                return $request;
            }, attempts: 3);
        } catch (CityGrantRequestException $exception) {
            throw $exception;
        } catch (UniqueConstraintViolationException $exception) {
            throw new CityGrantRequestException(
                CityGrantFailureReason::PendingRequest,
                ['nation_id' => $nation->id],
                $exception
            );
        } catch (ValidationException $exception) {
            throw self::mapRequestFailure($exception, $grant, $nation);
        }
    }

    /**
     * @throws ValidationException
     */
    public static function validateEligibility(CityGrant $grant, Nation $nation): void
    {
        if (! $grant->enabled) {
            throw ValidationException::withMessages([
                'policy' => 'This city grant is currently disabled.',
            ]);
        }

        // Make sure they don't have a pending city grant
        $hasPending = CityGrantRequest::where('nation_id', $nation->id)
            ->where('status', 'pending')
            ->exists();

        if ($hasPending) {
            throw ValidationException::withMessages([
                'pending_request' => 'You have a pending city grant.',
            ]);
        }

        // Check to see if they've gotten this city tier before
        $alreadyApprovedForCity = CityGrantRequest::where('nation_id', $nation->id)
            ->where('city_number', $grant->city_number)
            ->where('status', 'approved')
            ->exists();

        if ($alreadyApprovedForCity) {
            throw ValidationException::withMessages([
                'policy' => "You've already gotten that city grant",
            ]);
        }

        $validator = app(NationEligibilityValidator::class, ['nation' => $nation]);

        $validator->validateAllianceMembership();
        self::assertRequirementsEligible($grant, $nation, 'submission');
    }

    /**
     * Approve a city grant request and allocate funds.
     */
    public static function approveGrant(CityGrantRequest $request): void
    {
        app(SelfApprovalGuard::class)->ensureNotSelf(
            requestNationId: $request->nation_id,
            context: 'approve your own city grant request'
        );

        $approvedRequest = null;
        $deniedRequest = null;

        DB::transaction(function () use ($request, &$approvedRequest, &$deniedRequest) {
            $lockedRequest = CityGrantRequest::query()
                ->lockForUpdate()
                ->findOrFail($request->id);

            if ($lockedRequest->status !== 'pending') {
                Log::warning('City grant approval skipped because status is not pending.', [
                    'request_id' => $lockedRequest->id,
                    'status' => $lockedRequest->status,
                ]);

                return;
            }

            if (! SettingService::isGrantApprovalsEnabled()) {
                Log::warning('City grant approval blocked by global approvals kill switch.', [
                    'request_id' => $lockedRequest->id,
                ]);

                throw ValidationException::withMessages([
                    'Grant approvals are currently paused.',
                ]);
            }

            $grant = CityGrant::where('city_number', $lockedRequest->city_number)->first();

            if (! $grant || ! $grant->enabled) {
                Log::warning('City grant approval blocked because grant is disabled or missing.', [
                    'request_id' => $lockedRequest->id,
                    'city_number' => $lockedRequest->city_number,
                ]);

                throw ValidationException::withMessages([
                    'This city grant is currently disabled.',
                ]);
            }

            $nation = Nation::query()
                ->lockForUpdate()
                ->findOrFail($lockedRequest->nation_id);

            $validator = app(NationEligibilityValidator::class, ['nation' => $nation]);
            $validator->validateAllianceMembership();
            self::assertRequirementsEligible($grant, $nation, 'approval');

            // Fetch the recipient account
            $account = Account::findOrFail($lockedRequest->account_id);

            if ($account->nation_id !== $lockedRequest->nation_id) {
                Log::error('City grant approval denied due to account ownership mismatch.', [
                    'request_id' => $lockedRequest->id,
                    'account_id' => $account->id,
                    'account_nation_id' => $account->nation_id,
                    'request_nation_id' => $lockedRequest->nation_id,
                ]);

                $lockedRequest->update([
                    'status' => 'denied',
                    'denied_at' => now(),
                    'pending_key' => null,
                ]);

                $lockedRequest->nation->notify(
                    new CityGrantNotification($lockedRequest->nation_id, $lockedRequest->fresh(), 'denied')
                );

                app(PendingRequestsService::class)->flushCache();

                $deniedRequest = $lockedRequest->fresh();

                return;
            }

            app(AuthoritativeNationMembershipService::class)->validate($lockedRequest->nation_id);

            $adminId = Auth::id();
            $ipAddress = Request::ip();
            $correlationId = (string) Str::uuid();

            // Adjust account balance
            $adjustment = [
                'money' => $lockedRequest->grant_amount,
                'note' => "City Grant Approved for City #{$lockedRequest->city_number}",
            ];

            AccountService::adjustAccountBalance($account, $adjustment, $adminId, $ipAddress, [
                'correlation_id' => $correlationId,
                'city_grant_request_id' => $lockedRequest->id,
                'city_number' => $lockedRequest->city_number,
            ]);

            // Update grant request status
            $approvedAt = now();

            $lockedRequest->update([
                'status' => 'approved',
                'approved_at' => $approvedAt,
                'stay_until' => app(GrantStayPolicy::class)->stayUntil(GrantRepaymentProgram::CityGrant, $approvedAt),
                'pending_key' => null,
            ]);

            $lockedRequest->nation->notify(new CityGrantNotification($lockedRequest->nation_id, $lockedRequest, 'approved'));

            self::dispatchCityGrantExpenseEvent($lockedRequest, $account, $correlationId);

            self::logApprovalAnomalies($lockedRequest);

            app(PendingRequestsService::class)->flushCache();

            $approvedRequest = $lockedRequest->fresh();
        }, attempts: 3);

        if ($approvedRequest) {
            app(AuditLogger::class)->recordAfterCommit(
                category: 'grants',
                action: 'city_grant_approved',
                outcome: 'success',
                severity: 'info',
                subject: $approvedRequest,
                context: [
                    'related' => [
                        ['type' => 'Account', 'id' => (string) $approvedRequest->account_id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $approvedRequest->nation_id,
                        'city_number' => $approvedRequest->city_number,
                        'grant_amount' => $approvedRequest->grant_amount,
                    ],
                ],
                message: 'City grant approved.'
            );
        }

        if ($deniedRequest) {
            app(AuditLogger::class)->recordAfterCommit(
                category: 'grants',
                action: 'city_grant_denied',
                outcome: 'denied',
                severity: 'warning',
                subject: $deniedRequest,
                context: [
                    'related' => [
                        ['type' => 'Account', 'id' => (string) $deniedRequest->account_id, 'role' => 'account'],
                    ],
                    'data' => [
                        'nation_id' => $deniedRequest->nation_id,
                        'reason' => 'account_mismatch',
                    ],
                ],
                message: 'City grant denied.'
            );
        }
    }

    /**
     * Deny a city grant request.
     */
    public static function denyGrant(CityGrantRequest $request): void
    {
        $deniedRequest = null;

        DB::transaction(function () use ($request, &$deniedRequest) {
            $lockedRequest = CityGrantRequest::query()
                ->with('nation')
                ->lockForUpdate()
                ->findOrFail($request->id);

            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'request' => 'Grant is not pending.',
                ]);
            }

            app(SelfApprovalGuard::class)->ensureNotSelf(
                requestNationId: $lockedRequest->nation_id,
                context: 'deny your own city grant request'
            );

            $lockedRequest->update([
                'status' => 'denied',
                'denied_at' => now(),
                'pending_key' => null,
            ]);

            $deniedRequest = $lockedRequest->fresh();
        }, attempts: 3);

        $deniedRequest->nation->notify(new CityGrantNotification($deniedRequest->nation_id, $deniedRequest, 'denied'));

        app(PendingRequestsService::class)->flushCache();

        app(AuditLogger::class)->recordAfterCommit(
            category: 'grants',
            action: 'city_grant_denied',
            outcome: 'denied',
            severity: 'warning',
            subject: $deniedRequest,
            context: [
                'related' => [
                    ['type' => 'Account', 'id' => (string) $deniedRequest->account_id, 'role' => 'account'],
                ],
                'data' => [
                    'nation_id' => $deniedRequest->nation_id,
                    'city_number' => $deniedRequest->city_number,
                ],
            ],
            message: 'City grant denied.'
        );
    }

    /**
     * Count city grant requests awaiting review.
     */
    public static function countPending(): int
    {
        return CityGrantRequest::where('status', 'pending')->count();
    }

    private static function dispatchCityGrantExpenseEvent(
        CityGrantRequest $request,
        Account $account,
        ?string $correlationId = null
    ): void {
        $financeData = new AllianceFinanceData(
            direction: AllianceFinanceEntry::DIRECTION_EXPENSE,
            category: 'city_grant',
            description: "City grant approved for Nation #{$request->nation_id}",
            date: now(),
            nationId: $request->nation_id,
            accountId: $account->id,
            source: $request,
            money: (float) $request->grant_amount,
            meta: [
                'city_number' => $request->city_number,
                'request_id' => $request->id,
                'correlation_id' => $correlationId,
            ]
        );

        event(new AllianceExpenseOccurred($financeData->toArray()));
    }

    private static function logApprovalAnomalies(CityGrantRequest $request): void
    {
        $recentApprovals = CityGrantRequest::query()
            ->where('nation_id', $request->nation_id)
            ->where('status', 'approved')
            ->where('approved_at', '>=', now()->subMinutes(5))
            ->count();

        if ($recentApprovals > 1) {
            Log::warning('Multiple city grant approvals detected in a short window.', [
                'nation_id' => $request->nation_id,
                'request_id' => $request->id,
                'recent_approvals' => $recentApprovals,
            ]);
        }

        $threshold = (int) config('grants.alert_thresholds.city_grant_amount', 0);

        if ($threshold > 0 && $request->grant_amount >= $threshold) {
            Log::warning('City grant approval exceeds configured alert threshold.', [
                'request_id' => $request->id,
                'grant_amount' => $request->grant_amount,
                'threshold' => $threshold,
            ]);
        }
    }

    private static function assertRequirementsEligible(CityGrant $grant, Nation $nation, string $context): void
    {
        $requirementService = app(GrantRequirementService::class);
        $inspection = $requirementService->inspect($grant->requirements);

        if ($inspection['errors'] !== []) {
            Log::warning('City grant has malformed stored eligibility requirements.', [
                'city_grant_id' => $grant->id,
                'city_number' => $grant->city_number,
                'nation_id' => $nation->id,
                'context' => $context,
                'errors' => $inspection['errors'],
            ]);
        }

        $requirementService->assertEligible($grant->requirements, $nation);
    }

    private static function mapRequestFailure(
        ValidationException $exception,
        CityGrant $grant,
        Nation $nation
    ): CityGrantRequestException {
        $keys = array_keys($exception->errors());

        $reason = match (true) {
            in_array('pending_request', $keys, true) => CityGrantFailureReason::PendingRequest,
            in_array('policy', $keys, true) => CityGrantFailureReason::PolicyLimit,
            in_array('cooldown', $keys, true) => CityGrantFailureReason::Cooldown,
            in_array('audit', $keys, true) => CityGrantFailureReason::MissingAudit,
            in_array('data', $keys, true) => CityGrantFailureReason::InsufficientData,
            in_array('outage', $keys, true) => CityGrantFailureReason::ExternalOutage,
            in_array('grant', $keys, true) => self::classifyRequirementFailure($grant, $nation),
            default => CityGrantFailureReason::Eligibility,
        };

        return new CityGrantRequestException(
            $reason,
            ['validation_keys' => $keys],
            $exception
        );
    }

    private static function classifyRequirementFailure(
        CityGrant $grant,
        Nation $nation
    ): CityGrantFailureReason {
        $fields = self::failedRequirementFields($grant, $nation);

        if (array_intersect($fields, ['turns_since_last_city', 'turns_since_last_project']) !== []) {
            return CityGrantFailureReason::Cooldown;
        }

        if (in_array('mmr_score', $fields, true) && ! $nation->latestSignIn()->exists()) {
            return CityGrantFailureReason::MissingAudit;
        }

        $cityDataFields = ['total_infrastructure', 'avg_infrastructure_per_city'];
        $militaryDataFields = [
            'soldiers',
            'tanks',
            'aircraft',
            'ships',
            'missiles',
            'nukes',
            'spies',
            'soldiers_per_city',
            'tanks_per_city',
            'aircraft_per_city',
            'ships_per_city',
            'missiles_per_city',
            'nukes_per_city',
        ];
        $resourceDataFields = PWHelperService::resources(true, true);

        $isMissingCityData = array_intersect($fields, $cityDataFields) !== []
            && ! $nation->cities()->exists();
        $isMissingMilitaryData = array_intersect($fields, $militaryDataFields) !== []
            && ! $nation->latestSignIn()->exists()
            && ! $nation->military()->exists();
        $isMissingResourceData = array_intersect($fields, $resourceDataFields) !== []
            && ! $nation->latestSignIn()->exists()
            && ! $nation->resources()->exists();

        if ($isMissingCityData || $isMissingMilitaryData || $isMissingResourceData) {
            return CityGrantFailureReason::InsufficientData;
        }

        return CityGrantFailureReason::Eligibility;
    }

    /**
     * @return array<int, string>
     */
    private static function failedRequirementFields(CityGrant $grant, Nation $nation): array
    {
        $service = app(GrantRequirementService::class);
        $inspection = $service->inspect($grant->requirements);

        if (! is_array($inspection['normalized'])) {
            return [];
        }

        return array_values(array_unique(
            self::failedFieldsForRequirementNode($inspection['normalized'], $service, $nation)
        ));
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, string>
     */
    private static function failedFieldsForRequirementNode(
        array $node,
        GrantRequirementService $service,
        Nation $nation
    ): array {
        if ($service->evaluate($node, $nation)['passes']) {
            return [];
        }

        if (isset($node['field']) && is_string($node['field'])) {
            return [$node['field']];
        }

        $children = is_array($node['rules'] ?? null) ? $node['rules'] : [];

        if (($node['group'] ?? null) === 'not') {
            return collect($children)
                ->filter(fn (array $child): bool => $service->evaluate($child, $nation)['passes'])
                ->flatMap(fn (array $child): array => self::requirementNodeFields($child))
                ->values()
                ->all();
        }

        return collect($children)
            ->flatMap(fn (array $child): array => self::failedFieldsForRequirementNode($child, $service, $nation))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $node
     * @return array<int, string>
     */
    private static function requirementNodeFields(array $node): array
    {
        if (isset($node['field']) && is_string($node['field'])) {
            return [$node['field']];
        }

        return collect($node['rules'] ?? [])
            ->flatMap(fn (array $child): array => self::requirementNodeFields($child))
            ->values()
            ->all();
    }
}
