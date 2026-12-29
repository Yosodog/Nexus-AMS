<?php

namespace App\Services;

use App\Exceptions\UserErrorException;
use App\Models\GrantApplication;
use App\Models\Grants;
use App\Models\Nation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * The member side of grants: what the grant pages show and the checks an application
 * must pass. The website and the public API both go through this class.
 */
class MemberGrantService
{
    public const GRANT_DISABLED_MESSAGE = 'This grant is currently disabled.';

    public const ACCOUNT_NOT_OWNED_MESSAGE = 'You do not own the selected account.';

    public function __construct(
        private readonly GrantRequirementService $requirements,
        private readonly AllianceMembershipService $membership,
    ) {}

    /**
     * The grants the member navigation lists: enabled grants by name, and none at all
     * for a nation outside the alliance.
     *
     * @return Builder<Grants>
     */
    public function availableGrantsQuery(?Nation $nation): Builder
    {
        return Grants::query()
            ->where('is_enabled', true)
            ->when(
                ! $this->membership->contains($nation?->alliance_id),
                fn (Builder $grants) => $grants->whereRaw('1 = 0'),
            )
            ->orderBy('name');
    }

    /**
     * The nation's grant applications, newest first, limited to the columns a member may see.
     *
     * @return Builder<GrantApplication>
     */
    public function historyQuery(Nation $nation): Builder
    {
        $columns = array_merge([
            'id',
            'grant_id',
            'program_name_snapshot',
            'program_version_snapshot',
            'nation_id',
            'account_id',
            'status',
            'decision_reason_code',
            'decision_explanation',
            'submitted_at',
            'approved_at',
            'denied_at',
            'decided_at',
            'disbursed_at',
            'created_at',
            'updated_at',
        ], GrantApplication::PAYOUT_COLUMNS);

        return GrantApplication::query()
            ->select($columns)
            ->with('account:id,name')
            ->where('nation_id', $nation->id)
            ->latest('created_at');
    }

    public function hasApprovedApplication(Grants $grant, Nation $nation): bool
    {
        return $grant->applications()
            ->where('nation_id', $nation->id)
            ->where('status', 'approved')
            ->exists();
    }

    /**
     * Check the nation against the grant's requirements, the way the grant page reports it.
     *
     * @return array{passes: bool, failures: array<int, string>, summary: array<int, string>}
     */
    public function eligibilityReport(Grants $grant, Nation $nation): array
    {
        $inspection = $this->requirements->inspect($grant->validation_rules);

        if ($inspection['errors'] !== []) {
            Log::warning('Grant detail page encountered malformed stored validation rules.', [
                'grant_id' => $grant->id,
                'errors' => $inspection['errors'],
                'nation_id' => $nation->id,
            ]);
        }

        return $inspection['errors'] === []
            ? $this->requirements->evaluate($inspection['normalized'], $nation)
            : [
                'passes' => false,
                'failures' => ['This grant has invalid eligibility requirements. Please contact an administrator.'],
                'summary' => ['Grant requirements are currently unavailable because the saved configuration is invalid.'],
            ];
    }

    /**
     * Run the checks an application would face without submitting one.
     *
     * @return list<string> the reasons an application would be refused right now, empty when it would be accepted
     */
    public function applicationBlockers(Grants $grant, Nation $nation): array
    {
        try {
            GrantService::validateEligibility($grant, $nation);
        } catch (ValidationException $exception) {
            return collect($exception->errors())->flatten()->map(strval(...))->values()->all();
        }

        return [];
    }

    /**
     * Submit a grant application after the same checks the grant page runs.
     *
     * @throws UserErrorException
     * @throws ValidationException
     */
    public function apply(Grants $grant, Nation $nation, int $accountId): GrantApplication
    {
        if (! $grant->is_enabled) {
            throw new UserErrorException(self::GRANT_DISABLED_MESSAGE);
        }

        if (! $this->ownsAccount($nation, $accountId)) {
            throw new UserErrorException(self::ACCOUNT_NOT_OWNED_MESSAGE);
        }

        return GrantService::applyToGrant($grant, $nation, $accountId);
    }

    public function ownsAccount(Nation $nation, int $accountId): bool
    {
        return $nation->accounts()->where('id', $accountId)->exists();
    }
}
