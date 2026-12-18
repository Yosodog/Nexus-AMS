<?php

namespace App\Http\Resources\API\V1\Staff\Content;

use App\Models\Page;
use App\Services\PageEditorService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A custom page with its draft and published HTML, as the admin page editor sees it.
 * The HTML has always passed the server-side allowlist.
 *
 * @mixin Page
 */
class PageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $editor = app(PageEditorService::class);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'status' => $this->status,
            'status_label' => $editor->statusLabel($this->resource),
            'is_live' => $editor->isLive($this->resource),
            'is_special' => $editor->isSpecial($this->resource),
            'page_metadata' => $editor->pageMetadata($this->resource),
            'draft_metadata' => $editor->attributeArray($this->resource, 'draft_metadata') ?: null,
            'published_metadata' => $editor->attributeArray($this->resource, 'published_metadata') ?: null,
            'draft' => $this->draft,
            'published' => $this->published,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
