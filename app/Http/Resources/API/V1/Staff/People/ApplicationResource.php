<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Models\Application;
use App\Models\ApplicationMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A membership application as the admin applications pages show it. The interview transcript is
 * only present on the detail endpoint. Discord sync bookkeeping and request IDs are not exposed.
 *
 * @mixin Application
 */
class ApplicationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nation_id' => (int) $this->nation_id,
            'leader_name' => $this->leader_name_snapshot,
            'status' => $this->status->value,
            'status_label' => $this->status->presentation()['label'],
            'discord_user_id' => $this->discord_user_id,
            'discord_username' => $this->discord_username,
            'discord_channel_id' => $this->discord_channel_id,
            'submitted_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by_discord_id' => $this->approved_by_discord_id,
            'denied_at' => $this->denied_at?->toIso8601String(),
            'denied_by_discord_id' => $this->denied_by_discord_id,
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'cancelled_by_discord_id' => $this->cancelled_by_discord_id,
            'messages' => $this->when(
                $this->resource->relationLoaded('messages'),
                fn (): array => $this->messages
                    ->map(fn (ApplicationMessage $message): array => [
                        'id' => $message->id,
                        'discord_user_id' => $message->discord_user_id,
                        'discord_username' => $message->discord_username,
                        'is_staff' => (bool) $message->is_staff,
                        'content' => $message->content,
                        'sent_at' => $message->sent_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all(),
            ),
        ];
    }
}
