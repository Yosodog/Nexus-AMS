<?php

namespace App\Http\Resources\API\V1\Member;

use App\Enums\AlertDeliveryStatus;
use App\Models\AlertDelivery;
use App\Models\AlertOccurrence;
use App\Services\Alerts\AlertActivityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The outcome of a test alert: the recorded test event and where it was sent.
 *
 * @mixin AlertOccurrence
 */
class AlertTestResultResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $activity = app(AlertActivityService::class);
        $deliveries = $this->deliveries
            ->map(fn (AlertDelivery $delivery): array => $activity->deliveryForUser($request->user(), $delivery))
            ->values();

        return [
            'event_key' => $this->event_key,
            'is_test' => (bool) $this->is_test,
            'queued' => $deliveries->contains(
                fn (array $delivery): bool => $delivery['status'] === AlertDeliveryStatus::Queued->value,
            ),
            'deliveries' => AlertDeliveryResource::collection($deliveries)->resolve($request),
        ];
    }
}
