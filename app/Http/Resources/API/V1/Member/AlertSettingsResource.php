<?php

namespace App\Http\Resources\API\V1\Member;

use App\Models\AlertUserSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The caller's alert delivery preferences. Times are `HH:MM` in the stored timezone.
 *
 * @mixin AlertUserSetting
 */
class AlertSettingsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'timezone' => $this->timezone,
            'quiet_hours_start' => $this->time($this->quiet_hours_start),
            'quiet_hours_end' => $this->time($this->quiet_hours_end),
            'default_digest_time' => $this->time($this->default_digest_time),
            'default_digest_weekday' => (int) $this->default_digest_weekday,
            'discord_enabled' => (bool) $this->discord_enabled,
            'resource_shortfall_alerts_enabled' => (bool) $this->resource_shortfall_alerts_enabled,
            'saved' => $this->exists,
        ];
    }

    private function time(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? substr($value, 0, 5) : null;
    }
}
