<?php

namespace App\Http\Resources\API\V1\Staff\Content;

use App\Models\PageVersion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One saved version of a custom page. `content` is the sanitized HTML of that version.
 *
 * @mixin PageVersion
 */
class PageVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'content' => $this->editor_state,
            'page_metadata' => $this->page_metadata,
            'created_at' => $this->created_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(),
            'user' => $this->user === null ? null : [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ],
        ];
    }
}
