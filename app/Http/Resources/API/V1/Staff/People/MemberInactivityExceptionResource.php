<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Enums\MemberInactivityAutomation;
use App\Models\MemberInactivityException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A leave or inactivity exception, including the private staff notes. Only return this to callers
 * who passed the exception policy (view-members and manage-member-exceptions).
 *
 * @mixin MemberInactivityException
 */
class MemberInactivityExceptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nation_id' => (int) $this->nation_id,
            'category' => $this->category->value,
            'category_label' => $this->category->label(),
            'status' => $this->status(),
            'starts_at' => $this->starts_at->toIso8601String(),
            'ends_at' => $this->ends_at->toIso8601String(),
            'timezone' => $this->timezone,
            'member_reason' => $this->member_reason,
            'private_notes' => $this->private_notes,
            'affected_automations' => $this->affected_automations
                ->map(fn (MemberInactivityAutomation $automation): string => $automation->value)
                ->values()
                ->all(),
            'approved_at' => $this->approved_at?->toIso8601String(),
            'approved_by' => $this->staffName('approver', $this->approved_by_user_id),
            'last_reviewed_at' => $this->last_reviewed_at?->toIso8601String(),
            'last_reviewed_by' => $this->staffName('lastReviewer', $this->last_reviewed_by_user_id),
            'expired_at' => $this->expired_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'revoked_by' => $this->staffName('revokedBy', $this->revoked_by_user_id),
            'revocation_reason' => $this->revocation_reason,
        ];
    }

    /**
     * The same four states the admin page shows.
     */
    private function status(): string
    {
        if ($this->revoked_at !== null) {
            return 'revoked';
        }

        if ($this->expired_at !== null || $this->ends_at->lte(now())) {
            return 'expired';
        }

        return $this->starts_at->gt(now()) ? 'scheduled' : 'active';
    }

    /**
     * @return array{id: int, name: string|null}|null
     */
    private function staffName(string $relation, ?int $userId): ?array
    {
        if ($userId === null) {
            return null;
        }

        return [
            'id' => $userId,
            'name' => $this->resource->{$relation}?->name,
        ];
    }
}
