<?php

namespace App\Http\Resources\API\V1\Staff\Oversight;

use App\Models\AuditResult;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One current audit finding (a nation or city that matches a rule), with the evidence and
 * remediation state the admin violations page shows.
 *
 * @mixin AuditResult
 */
class AuditFindingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $details = is_array($this->details) ? $this->details : [];
        $evidence = is_array($details['evidence'] ?? null) ? $details['evidence'] : [];

        return [
            'id' => $this->id,
            'audit_rule_id' => $this->audit_rule_id,
            'rule' => $this->whenLoaded('rule', fn (): ?array => $this->rule === null ? null : [
                'id' => $this->rule->id,
                'name' => $this->rule->name,
                'priority' => $this->rule->priority?->value,
                'target_type' => $this->rule->target_type?->value,
            ]),
            'rule_revision' => (int) $this->rule_revision,
            'target_type' => $this->target_type->value,
            'nation_id' => $this->nation_id,
            'nation' => $this->nation === null ? null : [
                'id' => $this->nation->id,
                'nation_name' => $this->nation->nation_name,
                'leader_name' => $this->nation->leader_name,
            ],
            'city_id' => $this->city_id,
            'city' => $this->city === null ? null : [
                'id' => $this->city->id,
                'name' => $this->city->name,
            ],
            'summary' => isset($details['summary']) ? (string) $details['summary'] : null,
            'evidence' => collect($evidence)
                ->filter(fn (mixed $item): bool => is_array($item))
                ->map(fn (array $item): array => [
                    'scope' => (string) ($item['scope'] ?? 'criteria'),
                    'condition' => (string) ($item['condition'] ?? 'Audit condition'),
                    'observed_display' => (string) ($item['observed_display'] ?? 'Unavailable'),
                    'expected_display' => (string) ($item['expected_display'] ?? ''),
                    'matched' => (bool) ($item['matched'] ?? false),
                ])
                ->values(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'snoozed' => $this->isSnoozed(),
            'waived_until' => $this->waived_until?->toIso8601String(),
            'waived' => $this->isWaived(),
            'due_at' => $this->due_at?->toIso8601String(),
            'overdue' => $this->due_at?->isPast() ?? false,
            'remediation_note' => $this->remediation_note,
            'last_evaluated_at' => $this->last_evaluated_at?->toIso8601String(),
        ];
    }
}
