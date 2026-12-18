<?php

namespace App\Http\Resources\API\V1\Staff\Oversight;

use App\Models\AuditRule;
use App\Services\Audit\AuditOverviewService;
use App\Services\Audit\AuditRuleDefinitionService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An audit rule as staff see it. Viewers get what the rules list shows; the editable fields
 * (description, guidance, staff notes and the rule definition) need `manage-audits`, as on the website.
 *
 * @mixin AuditRule
 */
class AuditRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $canManage = (bool) $request->user()?->can('manage-audits');
        $hasDefinition = is_array($this->definition);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'target_type' => $this->target_type->value,
            'priority' => $this->priority->value,
            'enabled' => (bool) $this->enabled,
            'revision' => (int) $this->revision,
            'plain_language_summary' => $this->resource->getAttribute('plain_language_summary')
                ?? app(AuditOverviewService::class)->summarize($this->resource),
            'violations_count' => $this->whenCounted('results'),
            'last_evaluation' => [
                'status' => $this->last_evaluation_status?->value,
                'label' => $this->last_evaluation_status?->label(),
                'error' => $this->last_evaluation_error,
                'evaluated_at' => $this->last_evaluated_at?->toIso8601String(),
            ],
            $this->mergeWhen($canManage, fn (): array => [
                'description' => $this->description,
                'remediation_guidance' => $this->remediation_guidance,
                'admin_notes' => $this->admin_notes,
                'definition' => $hasDefinition ? $this->definition : null,
                'definition_fingerprint' => $hasDefinition
                    ? app(AuditRuleDefinitionService::class)->fingerprint($this->target_type, $this->definition)
                    : null,
            ]),
        ];
    }
}
