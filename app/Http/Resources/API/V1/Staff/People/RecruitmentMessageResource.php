<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Models\RecruitmentMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A recruitment message variant with its A/B test counters.
 *
 * @mixin RecruitmentMessage
 */
class RecruitmentMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'subject' => $this->subject,
            'message' => $this->message,
            'is_active' => (bool) $this->is_active,
            'tracking_url' => $this->tracking_url,
            'current_sends' => (int) $this->current_sends,
            'current_clicks' => (int) $this->current_clicks,
            'current_click_rate' => (float) $this->current_ctr,
            'lifetime_sends' => (int) $this->lifetime_sends,
            'lifetime_clicks' => (int) $this->lifetime_clicks,
            'lifetime_click_rate' => (float) $this->lifetime_ctr,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
