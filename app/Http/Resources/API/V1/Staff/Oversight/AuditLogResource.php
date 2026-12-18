<?php

namespace App\Http\Resources\API\V1\Staff\Oversight;

use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One audit log entry, limited to the columns the admin audit-log page shows.
 *
 * @mixin AuditLog
 */
class AuditLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'occurred_at' => $this->occurred_at?->toIso8601String(),
            'category' => $this->category,
            'action' => $this->action,
            'outcome' => $this->outcome,
            'severity' => $this->severity,
            'actor' => [
                'type' => $this->actor_type,
                'id' => $this->actor_id,
                'name' => $this->actor_name,
            ],
            'subject' => [
                'type' => $this->subject_type,
                'id' => $this->subject_id,
            ],
            'request_id' => $this->request_id,
            'ip' => $this->ip,
            'message' => $this->message,
            'context' => $this->context,
        ];
    }
}
