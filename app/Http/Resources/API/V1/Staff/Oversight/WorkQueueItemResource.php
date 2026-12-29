<?php

namespace App\Http\Resources\API\V1\Staff\Oversight;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One pending item in the staff work queue. Only the fields the admin work queue table shows.
 * The resource wraps the cached work item array.
 */
class WorkQueueItemResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => (string) $this->resource['key'],
            'type' => (string) $this->resource['type'],
            'type_label' => (string) $this->resource['type_label'],
            'id' => $this->resource['id'],
            'subject' => (string) $this->resource['subject'],
            'status' => [
                'label' => (string) $this->resource['status_label'],
                'intent' => (string) $this->resource['status_intent'],
            ],
            'urgency' => (string) $this->resource['urgency'],
            'due_at' => $this->resource['due_at'] ?? null,
            'overdue' => (bool) ($this->resource['is_overdue'] ?? false),
            'owner' => filled($this->resource['owner_key'] ?? null) ? [
                'key' => (string) $this->resource['owner_key'],
                'label' => (string) $this->resource['owner_label'],
            ] : null,
            'created_at' => (string) $this->resource['created_at'],
            'next_action_label' => (string) $this->resource['next_action_label'],
            'url' => (string) $this->resource['url'],
        ];
    }
}
