<?php

namespace App\Http\Resources\API\V1\Member;

use App\Http\Resources\Discord\AlertActivityResource as AlertEventLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * One entry of the caller's alert inbox, built from the array AlertActivityService produces.
 * Like the alert center page, it shows a summary and the market fields of the alert,
 * not the raw event payload.
 */
class AlertActivityResource extends JsonResource
{
    private const DETAIL_KEYS = ['label', 'resource', 'direction', 'threshold'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $activity */
        $activity = $this->resource;
        $payload = is_array($activity['payload'] ?? null) ? $activity['payload'] : [];
        $eventLabel = AlertEventLabels::eventLabel((string) $activity['event_key']);

        return [
            'activity_id' => $activity['activity_id'],
            'event_key' => $activity['event_key'],
            'event_label' => $eventLabel,
            'severity' => $activity['severity'],
            'summary' => $this->summary($payload, $eventLabel),
            'details' => (object) Arr::only($payload, self::DETAIL_KEYS),
            'is_test' => (bool) $activity['is_test'],
            'occurred_at' => $activity['occurred_at'],
            'observed_at' => $activity['observed_at'],
            'stale_at' => $activity['stale_at'],
            'read_at' => $activity['read_at'],
            'deliveries' => AlertDeliveryResource::collection($activity['deliveries'])->resolve($request),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function summary(array $payload, string $eventLabel): string
    {
        if (isset($payload['label'])) {
            return (string) $payload['label'];
        }

        if (isset($payload['resource'])) {
            return ucfirst((string) $payload['resource'])
                .' '.($payload['direction'] ?? 'crossed')
                .' '.number_format((float) ($payload['threshold'] ?? 0), 2);
        }

        return $eventLabel;
    }
}
