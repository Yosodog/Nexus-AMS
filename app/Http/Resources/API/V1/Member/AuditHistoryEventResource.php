<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\AuditResultEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * One entry of a member's audit remediation history. The acting user is not exposed.
 *
 * @mixin AuditResultEvent
 */
class AuditHistoryEventResource extends JsonResource
{
    private const DETAIL_KEYS = [
        'note_present',
        'snoozed_until',
        'waived_until',
        'due_at',
        'waiver_cleared',
        'previous_revision',
        'new_revision',
    ];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $metadata = is_array($this->metadata) ? $this->metadata : [];
        $snapshot = is_array($metadata['rule_snapshot'] ?? null) ? $metadata['rule_snapshot'] : [];

        return [
            'id' => $this->id,
            'audit_result_id' => $this->audit_result_id,
            'event_type' => $this->event_type,
            'rule' => [
                'name' => $snapshot['name'] ?? $this->rule?->name ?? 'Archived audit rule',
                'priority' => $snapshot['priority'] ?? $this->rule?->priority?->value,
                'revision' => isset($snapshot['revision']) ? (int) $snapshot['revision'] : null,
                'summary' => $snapshot['summary'] ?? null,
            ],
            'city' => $this->city === null ? null : [
                'id' => (int) $this->city->id,
                'name' => $this->city->name,
            ],
            'details' => (object) Arr::only($metadata, self::DETAIL_KEYS),
            'occurred_at' => $this->occurred_at?->toIso8601String(),
        ];
    }
}
