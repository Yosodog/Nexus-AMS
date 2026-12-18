<?php

namespace App\Services\Admin;

use App\Models\RecruitedNation;
use App\Models\RecruitmentMessage;
use App\Services\AllianceMembershipService;
use App\Services\AuditLogger;
use App\Services\RecruitmentService;
use App\Services\SettingService;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Staff operations on recruitment message variants: the dashboard numbers and the audited
 * create, update, delete and toggle actions. Shared by the admin page and the API.
 */
class RecruitmentAdminService
{
    public function __construct(
        private readonly RecruitmentService $recruitmentService,
        private readonly AuditLogger $auditLogger,
        private readonly AllianceMembershipService $membershipService,
    ) {}

    /**
     * Message variants, A/B test totals and the most recently messaged nations.
     *
     * @return array{
     *     variants: Collection<int, RecruitmentMessage>,
     *     activeVariantsCount: int,
     *     totalCurrentSends: int,
     *     totalCurrentClicks: int,
     *     currentCohortCtr: float,
     *     totalLifetimeSends: int,
     *     totalLifetimeClicks: int,
     *     lifetimeCtr: float,
     *     cohortStartedAt: CarbonInterface|null,
     *     latestNations: Collection<int, RecruitedNation>,
     *     primaryAllianceId: int
     * }
     */
    public function overview(): array
    {
        $variants = RecruitmentMessage::query()
            ->variants()
            ->orderBy('id')
            ->get();

        $activeVariants = $variants->where('is_active', true);
        $totalCurrentSends = (int) $activeVariants->sum('current_sends');
        $totalCurrentClicks = (int) $activeVariants->sum('current_clicks');
        $currentCohortCtr = $totalCurrentSends > 0
            ? round(($totalCurrentClicks / $totalCurrentSends) * 100, 1)
            : 0.0;

        $totalLifetimeSends = (int) $variants->sum('lifetime_sends');
        $totalLifetimeClicks = (int) $variants->sum('lifetime_clicks');
        $lifetimeCtr = $totalLifetimeSends > 0
            ? round(($totalLifetimeClicks / $totalLifetimeSends) * 100, 1)
            : 0.0;

        $latestNations = RecruitedNation::with(['nation', 'recruitmentMessage'])
            ->orderBy('primary_sent_at', 'desc')
            ->limit(20)
            ->get();

        return [
            'variants' => $variants,
            'activeVariantsCount' => $activeVariants->count(),
            'totalCurrentSends' => $totalCurrentSends,
            'totalCurrentClicks' => $totalCurrentClicks,
            'currentCohortCtr' => $currentCohortCtr,
            'totalLifetimeSends' => $totalLifetimeSends,
            'totalLifetimeClicks' => $totalLifetimeClicks,
            'lifetimeCtr' => $lifetimeCtr,
            'cohortStartedAt' => SettingService::getRecruitmentCurrentCohortStartedAt(),
            'latestNations' => $latestNations,
            'primaryAllianceId' => $this->membershipService->getPrimaryAllianceId(),
        ];
    }

    /**
     * Create a variant. This resets the current A/B test cohort for every variant.
     *
     * @param  array{name: string, subject: string, message: string, is_active?: bool}  $data
     */
    public function createMessage(array $data): RecruitmentMessage
    {
        $message = $this->recruitmentService->createMessage($data);

        $this->auditLogger->success(
            category: 'recruitment',
            action: 'recruitment_message_created',
            context: [
                'message_id' => $message->id,
                'name' => $message->name,
                'subject' => $message->subject,
                'tracking_key' => $message->tracking_key,
            ],
            message: "Recruitment message variant '{$message->name}' created. A/B testing cohort metrics have been reset."
        );

        return $message;
    }

    /**
     * @param  array{name: string, subject: string, message: string, is_active?: bool}  $data
     */
    public function updateMessage(RecruitmentMessage $message, array $data): RecruitmentMessage
    {
        $this->recruitmentService->updateMessage($message, $data);

        $this->auditLogger->success(
            category: 'recruitment',
            action: 'recruitment_message_updated',
            context: [
                'message_id' => $message->id,
                'name' => $message->name,
            ],
            message: "Recruitment message variant '{$message->name}' updated."
        );

        return $message;
    }

    public function deleteMessage(RecruitmentMessage $message): void
    {
        $name = $message->name;
        $this->recruitmentService->deleteMessage($message);

        $this->auditLogger->success(
            category: 'recruitment',
            action: 'recruitment_message_deleted',
            context: [
                'message_id' => $message->id,
                'name' => $name,
            ],
            message: "Recruitment message variant '{$name}' deleted."
        );
    }

    /**
     * Flip a variant between active and paused. Returns the new active state.
     */
    public function toggleMessage(RecruitmentMessage $message): bool
    {
        $isActive = $this->recruitmentService->toggleActive($message);
        $statusText = $isActive ? 'activated' : 'paused';

        $this->auditLogger->success(
            category: 'recruitment',
            action: 'recruitment_message_status_toggled',
            context: [
                'message_id' => $message->id,
                'is_active' => $isActive,
            ],
            message: "Recruitment message '{$message->name}' {$statusText}."
        );

        return $isActive;
    }
}
