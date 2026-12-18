<?php

namespace App\Http\Resources\API\V1\Member;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The receipt of one alert delivery (the web inbox or a Discord DM), built from the array
 * AlertActivityService produces. Provider message IDs and retry internals are left out.
 */
class AlertDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $delivery */
        $delivery = $this->resource;

        return [
            'id' => $delivery['id'],
            'alert_id' => $delivery['subscription_id'] ?? null,
            'destination' => $delivery['destination_kind'],
            'delivery_mode' => $delivery['delivery_mode'],
            'status' => $delivery['status'],
            'reason_code' => $delivery['reason_code'] ?? null,
            'scheduled_at' => $delivery['scheduled_at'] ?? null,
            'queued_at' => $delivery['queued_at'] ?? null,
            'delivered_at' => $delivery['delivered_at'] ?? null,
            'failed_at' => $delivery['failed_at'] ?? null,
        ];
    }
}
