<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\Nation;
use App\Models\NationSignIn;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The member dashboard as the public API shows it. Wraps the array built by
 * MemberDashboardService and exposes only whitelisted fields.
 */
class DashboardResource extends JsonResource
{
    private const UNITS = ['soldiers', 'tanks', 'aircraft', 'ships', 'missiles', 'nukes', 'spies'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $dashboard */
        $dashboard = $this->resource;
        /** @var Nation $nation */
        $nation = $dashboard['nation'];
        /** @var NationSignIn|null $latestSignIn */
        $latestSignIn = $dashboard['latestSignIn'] ?? null;

        return [
            'nation' => [
                'id' => (int) $nation->id,
                'nation_name' => $nation->nation_name,
                'leader_name' => $nation->leader_name,
                'alliance' => $nation->alliance === null ? null : [
                    'id' => (int) $nation->alliance->id,
                    'name' => $nation->alliance->name,
                ],
                'num_cities' => (int) $nation->num_cities,
                'score' => (float) $nation->score,
                'flag' => $nation->flag,
                'updated_at' => $nation->updated_at?->toIso8601String(),
                'last_synced_at' => $latestSignIn?->created_at?->toIso8601String(),
            ],
            'finance' => [
                'direct_deposit_last_30_days' => (float) ($dashboard['afterTaxIncomeTotal'] ?? 0),
                'tax_last_30_days' => (float) ($dashboard['taxTotal'] ?? 0),
                'lifetime_cash_grants' => $this->nullableFloat($dashboard['grantTotal'] ?? null),
                'outstanding_loan_principal' => $this->nullableFloat($dashboard['loanTotal'] ?? null),
                'payroll' => $this->payroll($dashboard),
            ],
            'readiness' => $this->readiness($dashboard, $nation, $latestSignIn),
            'attention' => [
                'count' => (int) ($dashboard['attentionCount'] ?? 0),
                'items' => array_map($this->attentionItem(...), $dashboard['attentionItems'] ?? []),
            ],
            'inactivity_exceptions' => array_map(
                fn (array $effect): array => [
                    'category' => $effect['category'],
                    'reason' => $effect['reason'],
                    'starts_at' => $this->date($effect['starts_at'] ?? null),
                    'ends_at' => $this->date($effect['ends_at'] ?? null),
                    'timezone' => $effect['timezone'],
                    'paused_actions' => array_values($effect['effects']),
                ],
                $dashboard['memberInactivityExceptionEffects'] ?? [],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $dashboard
     * @return array{active: bool, enrolled: bool, grade: string|null, weekly_amount: float|null, daily_amount: float|null, paid_last_30_days: float}
     */
    private function payroll(array $dashboard): array
    {
        $grade = $dashboard['payrollGrade'] ?? null;
        $enrolled = ($dashboard['payrollMember'] ?? null) !== null && $grade !== null;

        return [
            'active' => (bool) ($dashboard['payrollIsActive'] ?? false),
            'enrolled' => $enrolled,
            'grade' => $enrolled ? $grade->name : null,
            'weekly_amount' => $enrolled ? (float) $grade->weekly_amount : null,
            'daily_amount' => $enrolled ? $this->nullableFloat($dashboard['payrollDailyAmount'] ?? null) : null,
            'paid_last_30_days' => (float) ($dashboard['payrollMonthlyTotal'] ?? 0),
        ];
    }

    /**
     * Mirrors the readiness panel of the dashboard page: the score is clamped to 0-100 and
     * requirements only count as met once a snapshot exists.
     *
     * @param  array<string, mixed>  $dashboard
     * @return array<string, mixed>
     */
    private function readiness(array $dashboard, Nation $nation, ?NationSignIn $latestSignIn): array
    {
        $hasSnapshot = $latestSignIn !== null;
        $resourcesMet = (bool) ($dashboard['mmrResourcesMet'] ?? false);
        $unitsMet = (bool) ($dashboard['mmrUnitsMet'] ?? false);
        $requirements = $dashboard['mmrUnitRequirements'] ?? [];

        return [
            'status' => match (true) {
                ! $hasSnapshot => 'awaiting_sync',
                $resourcesMet && $unitsMet => 'requirements_met',
                default => 'action_needed',
            },
            'score' => min(100, max(0, (float) ($dashboard['mmrScore'] ?? 0))),
            'resources_met' => $hasSnapshot && $resourcesMet,
            'units_met' => $hasSnapshot && $unitsMet,
            'tier_city_count' => ($dashboard['mmrTier'] ?? null)?->city_count,
            'snapshot_at' => $latestSignIn?->created_at?->toIso8601String(),
            'resources' => (object) collect($dashboard['mmrResourceBreakdown'] ?? [])
                ->map(fn (array $row): array => [
                    'have' => (float) ($row['have'] ?? 0),
                    'required' => (float) ($row['required'] ?? 0),
                    'weight' => (float) ($row['weight'] ?? 0),
                    'progress' => (float) ($row['progress'] ?? 0),
                    'met' => (bool) ($row['met'] ?? false),
                ])
                ->all(),
            'units' => (object) ($requirements === [] ? [] : collect(self::UNITS)
                ->mapWithKeys(function (string $unit) use ($latestSignIn, $nation, $requirements): array {
                    $current = (int) ($latestSignIn->{$unit} ?? $nation->{$unit} ?? 0);
                    $required = (int) ($requirements[$unit] ?? 0);

                    return [$unit => [
                        'have' => $current,
                        'required' => $required,
                        'met' => $required === 0 || $current >= $required,
                    ]];
                })
                ->all()),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function attentionItem(array $item): array
    {
        return [
            'id' => $item['id'],
            'urgency' => (int) $item['urgency'],
            'intent' => $item['intent'],
            'label' => $item['label'],
            'title' => $item['title'],
            'description' => $item['description'],
            'action' => $item['action'],
            'url' => $item['url'],
            'external' => (bool) ($item['external'] ?? false),
            'updated_at' => $this->date($item['updated_at'] ?? null),
        ];
    }

    private function nullableFloat(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }

    private function date(mixed $value): ?string
    {
        return $value instanceof CarbonInterface ? $value->toIso8601String() : null;
    }
}
