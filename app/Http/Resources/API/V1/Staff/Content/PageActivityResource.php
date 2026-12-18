<?php

namespace App\Http\Resources\API\V1\Staff\Content;

use App\Models\PageActivityLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of a custom page's editing history.
 *
 * @mixin PageActivityLog
 */
class PageActivityResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'metadata' => $this->metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'user' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
        ];
    }
}
