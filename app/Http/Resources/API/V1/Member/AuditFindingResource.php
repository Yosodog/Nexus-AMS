<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\AuditResult;
use App\Services\Audit\AuditRuleDefinitionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One audit finding as its member sees it. Evidence is limited to the conditions
 * marked member-safe, exactly as on the audit page; rule definitions and staff notes stay out.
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
        $rule = $this->rule;
        $city = $this->city;
        $safeDetails = app(AuditRuleDefinitionService::class)
            ->memberSafeDetails(is_array($this->details) ? $this->details : null);

        return [
            'id' => $this->id,
            'rule' => [
                'name' => $rule?->name ?? 'Audit finding',
                'description' => $rule?->description,
                'priority' => $rule?->priority->value ?? 'info',
                'remediation_guidance' => $rule?->remediation_guidance,
                'revision' => (int) $this->rule_revision,
            ],
            'target_type' => $this->target_type->value,
            'city' => $city === null ? null : [
                'id' => (int) $city->id,
                'name' => $city->name,
            ],
            'summary' => $safeDetails['summary'] ?? null,
            'evidence' => $safeDetails['evidence'] ?? [],
            'first_detected_at' => $this->first_detected_at?->toIso8601String(),
            'last_evaluated_at' => $this->last_evaluated_at?->toIso8601String(),
            'due_at' => $this->due_at?->toIso8601String(),
            'overdue' => $this->due_at !== null && $this->due_at->isPast(),
            'acknowledged_at' => $this->acknowledged_at?->toIso8601String(),
            'snoozed' => $this->isSnoozed(),
            'snoozed_until' => $this->snoozed_until?->toIso8601String(),
            'waived' => $this->isWaived(),
            'waived_until' => $this->waived_until?->toIso8601String(),
            'remediation_note' => $this->remediation_note,
        ];
    }
}
