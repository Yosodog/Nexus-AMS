<?php

namespace App\Services\GrantRepayments;

use App\Enums\GrantRepaymentStatus;
use App\Models\GrantRepayment;
use App\Models\User;
use App\Services\AllianceMembershipService;
use App\Services\AuditLogger;
use App\Services\SelfApprovalGuard;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Closes repayment flags. This records a decision only; it never moves money.
 */
class GrantRepaymentResolver
{
    public function __construct(
        private readonly AllianceMembershipService $membershipService,
        private readonly SelfApprovalGuard $selfApprovalGuard,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  list<int>  $repaymentIds
     * @return Collection<int, GrantRepayment>
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function resolve(array $repaymentIds, GrantRepaymentStatus $resolution, User $actor): Collection
    {
        return DB::transaction(function () use ($repaymentIds, $resolution, $actor): Collection {
            $repayments = GrantRepayment::query()
                ->with('nation')
                ->whereKey($repaymentIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($repayments as $repayment) {
                Gate::forUser($actor)->authorize($repayment->program->manageAbility());
                $this->selfApprovalGuard->ensureNotSelf(
                    requestNationId: $repayment->nation_id,
                    context: 'resolve your own grant repayment',
                );
            }

            $outstanding = $repayments->filter(
                fn (GrantRepayment $repayment): bool => $repayment->status === GrantRepaymentStatus::Outstanding,
            );

            if ($outstanding->count() !== count(array_unique($repaymentIds))) {
                throw ValidationException::withMessages([
                    'repayment_ids' => 'Someone else already resolved one of these grants. Check the current list and try again.',
                ]);
            }

            return $outstanding->each(fn (GrantRepayment $repayment) => $this->close($repayment, $resolution, $actor))->values();
        });
    }

    private function close(GrantRepayment $repayment, GrantRepaymentStatus $resolution, User $actor): void
    {
        $repayment->update([
            'status' => $resolution,
            'active_key' => $this->releasesAward($repayment, $resolution) ? null : 1,
            'resolved_by_user_id' => $actor->getKey(),
            'resolved_at' => now(),
        ]);

        $this->auditLogger->recordAfterCommit(
            category: 'grants',
            action: $resolution === GrantRepaymentStatus::Paid ? 'grant_repayment_paid' : 'grant_repayment_not_required',
            subject: $repayment,
            context: [
                'data' => [
                    'nation_id' => $repayment->nation_id,
                    'program' => $repayment->program->value,
                    'source_id' => $repayment->source_id,
                    'label' => $repayment->label,
                    'amounts' => $repayment->amounts,
                ],
            ],
            message: $resolution === GrantRepaymentStatus::Paid
                ? 'Grant repayment marked as paid.'
                : 'Grant repayment marked as not required.',
        );
    }

    /**
     * Dropping the flag because the member came back must not exempt them from the rest of the
     * window, so the award can be flagged again if they leave a second time.
     */
    private function releasesAward(GrantRepayment $repayment, GrantRepaymentStatus $resolution): bool
    {
        $nation = $repayment->nation;

        return $resolution === GrantRepaymentStatus::NotRequired
            && $nation !== null
            && ! $nation->trashed()
            && $this->membershipService->contains($nation->alliance_id);
    }
}
