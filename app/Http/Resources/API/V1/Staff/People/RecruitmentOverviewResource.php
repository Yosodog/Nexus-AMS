<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Models\RecruitedNation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The recruitment dashboard: message variants, A/B test totals and the latest nations messaged.
 * Wraps `RecruitmentAdminService::overview()`. Recruitment settings are deliberately left out.
 *
 * @property-read array<string, mixed> $resource
 */
class RecruitmentOverviewResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        $primaryAllianceId = (int) $data['primaryAllianceId'];

        return [
            'messages' => RecruitmentMessageResource::collection($data['variants'])->resolve($request),
            'stats' => [
                'active_messages' => (int) $data['activeVariantsCount'],
                'cohort_started_at' => $data['cohortStartedAt']?->toIso8601String(),
                'current_sends' => (int) $data['totalCurrentSends'],
                'current_clicks' => (int) $data['totalCurrentClicks'],
                'current_click_rate' => (float) $data['currentCohortCtr'],
                'lifetime_sends' => (int) $data['totalLifetimeSends'],
                'lifetime_clicks' => (int) $data['totalLifetimeClicks'],
                'lifetime_click_rate' => (float) $data['lifetimeCtr'],
            ],
            'recent_recipients' => collect($data['latestNations'])
                ->map(fn (RecruitedNation $record): array => [
                    'nation_id' => (int) $record->nation_id,
                    'leader_name' => $record->nation?->leader_name,
                    'joined' => $record->nation !== null && (int) $record->nation->alliance_id === $primaryAllianceId,
                    'message_id' => $record->recruitment_message_id === null ? null : (int) $record->recruitment_message_id,
                    'message_name' => $record->recruitmentMessage?->name,
                    'sent_at' => $record->primary_sent_at?->toIso8601String(),
                    'follow_up_scheduled_for' => $record->follow_up_scheduled_for?->toIso8601String(),
                    'follow_up_sent_at' => $record->follow_up_sent_at?->toIso8601String(),
                ])
                ->values()
                ->all(),
        ];
    }
}
