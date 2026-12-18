<?php

namespace App\Services\Audit;

use App\Enums\AuditEvaluationStatus;
use App\Enums\AuditPriority;
use App\Enums\AuditTargetType;
use App\Models\AuditResult;
use App\Models\AuditRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * The read side of staff audit administration. The admin pages and the public API both
 * build their lists from here, so the filters and counts cannot drift apart.
 */
final class AuditOverviewService
{
    public const RUN_QUEUED_NOTICE = 'Audit run queued. Violations will refresh after processing.';

    public const REMINDER_NOTICE = 'Audit reminders are delivered automatically in the daily digest.';

    public const RULE_NEEDS_REBUILD = 'Needs rebuild in the guided editor.';

    private const PRIORITY_ORDER = "CASE priority WHEN 'high' THEN 0 WHEN 'medium' THEN 1 WHEN 'low' THEN 2 WHEN 'info' THEN 3 ELSE 4 END";

    public function __construct(private readonly AuditRuleDefinitionService $definitions) {}

    /**
     * Everything the audit overview shows: every rule, the headline counts and the findings that need attention first.
     *
     * @return array{
     *     rules: Collection<int, AuditRule>,
     *     summary: array{
     *         total_rules: int,
     *         enabled_rules: int,
     *         violations_total: int,
     *         violations_by_priority: array<string, int>,
     *         violations_by_target: array<string, int>,
     *         overdue_findings: int,
     *         unhealthy_rules: int
     *     },
     *     attention_findings: Collection<int, AuditResult>
     * }
     */
    public function overview(): array
    {
        $rules = $this->withSummaries($this->rulesQuery([])->get());

        $violationsByPriority = AuditResult::query()
            ->current()
            ->join('audit_rules', 'audit_results.audit_rule_id', '=', 'audit_rules.id')
            ->select('audit_rules.priority', DB::raw('count(*) as aggregate'))
            ->groupBy('audit_rules.priority')
            ->pluck('aggregate', 'audit_rules.priority')
            ->toArray();

        $violationsByTarget = AuditResult::query()
            ->current()
            ->select('target_type', DB::raw('count(*) as aggregate'))
            ->groupBy('target_type')
            ->pluck('aggregate', 'target_type')
            ->toArray();

        $summary = [
            'total_rules' => $rules->count(),
            'enabled_rules' => $rules->where('enabled', true)->count(),
            'violations_total' => array_sum($violationsByPriority),
            'violations_by_priority' => $violationsByPriority,
            'violations_by_target' => $violationsByTarget,
            'overdue_findings' => AuditResult::query()->current()->whereNotNull('due_at')->where('due_at', '<', now())->count(),
            'unhealthy_rules' => $rules->filter(fn (AuditRule $rule): bool => in_array(
                $rule->last_evaluation_status?->value,
                ['warning', 'failed', 'migration_failed'],
                true,
            ))->count(),
        ];

        $attentionFindings = AuditResult::query()
            ->current()
            ->with([
                'rule:id,name,priority,target_type',
                'nation:id,nation_name,leader_name',
                'city:id,nation_id,name',
            ])
            ->where(function ($query): void {
                $query->whereHas('rule', fn ($query) => $query->where('priority', 'high'))
                    ->orWhere(function ($query): void {
                        $query->whereNotNull('due_at')->where('due_at', '<', now());
                    });
            })
            ->orderByRaw('CASE WHEN due_at IS NOT NULL AND due_at < ? THEN 0 ELSE 1 END', [now()])
            ->orderBy('due_at')
            ->limit(8)
            ->get();

        return [
            'rules' => $rules,
            'summary' => $summary,
            'attention_findings' => $attentionFindings,
        ];
    }

    /**
     * Audit rules with their current violation count, highest priority first.
     *
     * @param  array<string, mixed>  $filters  target, priority, status, enabled ("0" or "1") and search
     * @return Builder<AuditRule>
     */
    public function rulesQuery(array $filters): Builder
    {
        $query = AuditRule::query()->withCount(['results' => fn ($query) => $query->current()]);

        if ($target = AuditTargetType::tryFrom((string) ($filters['target'] ?? ''))) {
            $query->where('target_type', $target);
        }

        if ($priority = AuditPriority::tryFrom((string) ($filters['priority'] ?? ''))) {
            $query->where('priority', $priority);
        }

        if ($status = AuditEvaluationStatus::tryFrom((string) ($filters['status'] ?? ''))) {
            $query->where('last_evaluation_status', $status);
        }

        if (array_key_exists('enabled', $filters) && in_array((string) $filters['enabled'], ['0', '1'], true)) {
            $query->where('enabled', (string) $filters['enabled'] === '1');
        }

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        return $query->orderByRaw(self::PRIORITY_ORDER)->orderBy('name');
    }

    /**
     * Current findings of one rule, most recently checked first.
     *
     * @param  array<string, mixed>  $filters  acknowledgement, waiver, due and target
     * @return HasMany<AuditResult, AuditRule>
     */
    public function violationsQuery(AuditRule $rule, array $filters): HasMany
    {
        $query = $rule->results()
            ->current()
            ->with([
                'nation:id,leader_name,nation_name,score,num_cities,color',
                'city:id,nation_id,name,infrastructure,land,powered',
            ]);

        $acknowledgement = $filters['acknowledgement'] ?? null;

        if ($acknowledgement === 'acknowledged') {
            $query->whereNotNull('acknowledged_at');
        } elseif ($acknowledgement === 'unacknowledged') {
            $query->whereNull('acknowledged_at');
        }

        $waiver = $filters['waiver'] ?? null;

        if ($waiver === 'active') {
            $query->where('waived_until', '>', now());
        } elseif ($waiver === 'none') {
            $query->where(function ($query): void {
                $query->whereNull('waived_until')->orWhere('waived_until', '<=', now());
            });
        }

        match ($filters['due'] ?? null) {
            'overdue' => $query->whereNotNull('due_at')->where('due_at', '<', now()),
            'upcoming' => $query->where('due_at', '>=', now()),
            'none' => $query->whereNull('due_at'),
            default => null,
        };

        if ($target = trim((string) ($filters['target'] ?? ''))) {
            $query->where(function ($query) use ($target): void {
                $query->whereHas('nation', function ($query) use ($target): void {
                    $query->where('nation_name', 'like', "%{$target}%")
                        ->orWhere('leader_name', 'like', "%{$target}%");
                })->orWhereHas('city', fn ($query) => $query->where('name', 'like', "%{$target}%"));
            });
        }

        return $query->orderByDesc('last_evaluated_at');
    }

    /**
     * Set `plain_language_summary` on every rule.
     *
     * @param  Collection<int, AuditRule>  $rules
     * @return Collection<int, AuditRule>
     */
    public function withSummaries(Collection $rules): Collection
    {
        return $rules->each(function (AuditRule $rule): void {
            $rule->setAttribute('plain_language_summary', $this->summarize($rule));
        });
    }

    /**
     * The rule's conditions in plain words, or the fallback when the stored definition is unusable.
     */
    public function summarize(AuditRule $rule, string $fallback = self::RULE_NEEDS_REBUILD): string
    {
        return is_array($rule->definition)
            ? $this->definitions->summarize($rule->definition, $rule->target_type)
            : $fallback;
    }
}
