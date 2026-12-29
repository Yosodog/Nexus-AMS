<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\DataTransferObjects\Admin\MemberTimelineItem;
use App\DataTransferObjects\Admin\MemberTimelineResult;
use App\Enums\MemberTimelineCategory;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Loan;
use App\Models\Nation;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * The staff member page as data. Wraps the array `MemberStatsService::getNationStats()` builds
 * for the admin page, plus the inactivity exceptions and timeline the page loads next to it.
 * Each section is gated by the permission flag the service computed for the caller, so a
 * section the admin page hides is absent here too.
 *
 * @property-read array<string, mixed> $resource
 */
class MemberDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource;
        /** @var Nation $nation */
        $nation = $data['nation'];
        /** @var MemberTimelineResult $timeline */
        $timeline = $data['memberTimeline'];
        $lastCities = $data['lastCities'];

        return [
            'nation' => [
                'id' => $nation->id,
                'leader_name' => $nation->leader_name,
                'nation_name' => $nation->nation_name,
                'alliance_id' => $nation->alliance_id === null ? null : (int) $nation->alliance_id,
                'alliance_position' => $nation->alliance_position,
                'last_synced_at' => self::iso($data['lastUpdatedAt']),
            ],
            'score' => (float) $data['lastScore'],
            'cities' => (int) (is_numeric($lastCities) ? $lastCities : $nation->num_cities),
            'score_history' => collect($data['scoreHistory'])
                ->map(fn ($row): array => [
                    'date' => $row->created_at->toDateString(),
                    'score' => (float) $row->score,
                ])
                ->values(),
            'taxes' => $this->when((bool) $data['canViewTaxes'], fn (): array => [
                'last_30_days' => [
                    'total_money' => (float) $data['taxSummary']['total_money'],
                    'window_starts_at' => self::iso($data['taxSummary']['window_starts_at']),
                    'window_ends_at' => self::iso($data['taxSummary']['window_ends_at']),
                    'latest_recorded_at' => self::iso($data['taxSummary']['latest_recorded_at']),
                ],
                'daily_history' => collect($data['taxHistory'])->values()->all(),
                'last_7_days' => collect($data['recentTaxes'])->values()->all(),
            ]),
            'resource_history' => $this->when(
                (bool) $data['canViewMmr'],
                fn (): array => collect($data['resourceSignInHistory'])
                    ->map(fn (array $row): array => [
                        'date' => $row['date'],
                        'money' => (float) $row['money'],
                        'steel' => (float) $row['steel'],
                        'aluminum' => (float) $row['aluminum'],
                        'gasoline' => (float) $row['gasoline'],
                        'munitions' => (float) $row['munitions'],
                    ])
                    ->values()
                    ->all(),
            ),
            'recent_loans' => $this->when(
                (bool) $data['canViewLoans'],
                fn (): array => collect($data['recentLoans'])
                    ->map(fn (Loan $loan): array => [
                        'id' => $loan->id,
                        'amount' => (float) $loan->amount,
                        'status' => $loan->status,
                        'status_label' => $loan->statusPresentation()['label'],
                        'requested_at' => self::iso($loan->created_at),
                    ])
                    ->values()
                    ->all(),
            ),
            'recent_grants' => $this->when(
                (bool) $data['canViewGrants'],
                fn (): array => collect($data['recentCustomGrants'])
                    ->map(fn (GrantApplication $application): array => [
                        'id' => $application->id,
                        'grant_id' => $application->grant_id,
                        'program_name' => $application->program_name_snapshot,
                        'program_version' => $application->program_version_snapshot,
                        'status' => $application->status,
                        'decision_reason' => $application->decision_reason_code?->value,
                        'decision_reason_label' => $application->decision_reason_code?->label(),
                        'decision_explanation' => $application->memberDecisionExplanation(),
                        ...($data['canManageGrants'] ? ['internal_note' => $application->decision_internal_note] : []),
                        'submitted_at' => self::iso($application->submittedAtForHistory()),
                        'decided_at' => self::iso($application->decidedAtForHistory()),
                        'disbursed_at' => self::iso($application->disbursed_at),
                    ])
                    ->values()
                    ->all(),
            ),
            'recent_city_grants' => $this->when(
                (bool) $data['canViewCityGrants'],
                fn (): array => collect($data['recentCityGrants'])
                    ->map(fn (CityGrantRequest $cityGrant): array => [
                        'id' => $cityGrant->id,
                        'city_number' => (int) $cityGrant->city_number,
                        'status' => match (true) {
                            filled($cityGrant->approved_at) => 'approved',
                            filled($cityGrant->denied_at) => 'denied',
                            default => 'pending',
                        },
                        'requested_at' => self::iso($cityGrant->created_at),
                    ])
                    ->values()
                    ->all(),
            ),
            'accounts' => $this->when(
                (bool) $data['canViewAccounts'],
                fn (): array => collect($data['memberAccounts'])
                    ->map(fn (array $account): array => [
                        'id' => $account['id'],
                        'name' => $account['name'],
                        'frozen' => (bool) $account['frozen'],
                        'resources' => $account['resources'],
                        'updated_at' => self::iso($account['updated_at']),
                    ])
                    ->values()
                    ->all(),
            ),
            'inactivity_exceptions' => $this->when(
                (bool) $data['canManageMemberExceptions'],
                fn (): array => MemberInactivityExceptionResource::collection($data['memberInactivityExceptions'])->resolve($request),
            ),
            'timeline' => [
                'items' => $timeline->items
                    ->map(fn (MemberTimelineItem $item): array => [
                        'key' => $item->sourceKey,
                        'category' => $item->category->value,
                        'occurred_at' => $item->occurredAt->toIso8601String(),
                        'actor_kind' => $item->actorKind,
                        'actor' => $item->actorLabel,
                        'summary' => $item->summary,
                        'status' => $item->statusLabel,
                        'record' => $item->sourceLabel,
                    ])
                    ->values(),
                'available_categories' => self::categories($timeline->availableCategories),
                'selected_categories' => self::categories($timeline->selectedCategories),
                'unavailable_categories' => self::categories($timeline->unavailableCategories),
                'is_truncated' => $timeline->isTruncated,
                'limit' => $timeline->displayLimit,
            ],
        ];
    }

    /**
     * @param  list<MemberTimelineCategory>  $categories
     * @return list<string>
     */
    private static function categories(array $categories): array
    {
        return array_map(static fn (MemberTimelineCategory $category): string => $category->value, $categories);
    }

    private static function iso(mixed $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toIso8601String();
        }

        return filled($value) ? Carbon::parse((string) $value)->toIso8601String() : null;
    }
}
