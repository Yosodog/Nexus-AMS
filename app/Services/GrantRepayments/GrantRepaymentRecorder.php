<?php

namespace App\Services\GrantRepayments;

use App\DataTransferObjects\GrantRepayments\GrantCommitment;
use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentStatus;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\GrantRepayment;
use App\Models\Nation;
use App\Services\AllianceMembershipService;
use App\Services\AuditLogger;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;

/**
 * Flags grants to be paid back when a member leaves before their "stay until" date.
 */
class GrantRepaymentRecorder
{
    public function __construct(
        private readonly GrantStayPolicy $stayPolicy,
        private readonly AllianceMembershipService $membershipService,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Flag every award that is still inside its window. Safe to repeat: the unique index on
     * (program, source_id, active_key) keeps the departure alert and the scheduled check from
     * flagging the same award twice.
     *
     * @return Collection<int, GrantRepayment> Only the flags created by this call.
     */
    public function flagDeparture(Nation $nation, DepartureDetection $detectedBy): Collection
    {
        if (! $nation->trashed() && $this->membershipService->contains($nation->alliance_id)) {
            return collect();
        }

        $flags = collect($this->stayPolicy->requiredPrograms())
            ->flatMap(fn ($program) => $this->stayPolicy->unflaggedAwards($program)
                ->where('nation_id', $nation->getKey())
                ->orderBy('id')
                ->get())
            ->map(fn (GrantApplication|CityGrantRequest $award): ?GrantRepayment => $this->flag(
                $nation,
                GrantCommitment::fromAward($award),
                $detectedBy,
            ))
            ->filter()
            ->values();

        if ($flags->isNotEmpty()) {
            $this->auditLogger->recordAfterCommit(
                category: 'grants',
                action: 'grant_repayments_flagged',
                severity: 'warning',
                subject: $nation,
                context: [
                    'related' => $flags->map(fn (GrantRepayment $flag): array => [
                        'type' => 'GrantRepayment',
                        'id' => (string) $flag->getKey(),
                        'role' => 'repayment',
                    ])->all(),
                    'data' => [
                        'nation_id' => $nation->getKey(),
                        'detected_by' => $detectedBy->value,
                        'grants' => $flags->pluck('label')->all(),
                    ],
                ],
                message: 'Former member flagged to pay back grants.',
            );
        }

        return $flags;
    }

    private function flag(Nation $nation, GrantCommitment $commitment, DepartureDetection $detectedBy): ?GrantRepayment
    {
        try {
            return GrantRepayment::query()->create([
                'nation_id' => $commitment->nationId,
                'leader_name' => $nation->leader_name,
                'nation_name' => $nation->nation_name,
                'program' => $commitment->program,
                'source_id' => $commitment->sourceId,
                'label' => $commitment->label,
                'amounts' => $commitment->amounts,
                'granted_at' => $commitment->grantedAt,
                'stay_until' => $commitment->stayUntil,
                'detected_by' => $detectedBy,
                'detected_at' => now(),
                'status' => GrantRepaymentStatus::Outstanding,
                'active_key' => 1,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }
}
