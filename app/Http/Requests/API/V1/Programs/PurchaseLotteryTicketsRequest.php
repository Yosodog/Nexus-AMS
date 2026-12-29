<?php

namespace App\Http\Requests\API\V1\Programs;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Requests\PurchaseLotteryTicketsRequest as WebPurchaseLotteryTicketsRequest;
use App\Services\LotteryService;
use Ramsey\Uuid\Uuid;

/**
 * The website's purchase request, fed from the API's conventions:
 *
 *  - the purchase identifier the lottery stores comes from the Idempotency-Key header
 *    (made unique per user), so a retry can never charge twice, even after the
 *    middleware's replay cache has expired;
 *  - `drawing_id` defaults to the drawing that is open right now.
 *
 * Authorization and rules are inherited unchanged; only the wording of three messages
 * is adjusted, because the website's versions tell the member to refresh the page.
 */
class PurchaseLotteryTicketsRequest extends WebPurchaseLotteryTicketsRequest
{
    protected function prepareForValidation(): void
    {
        $user = $this->user();
        $headerKey = trim((string) $this->header(EnsureApiIdempotency::HEADER, ''));

        $this->merge([
            'idempotency_key' => $user !== null && $headerKey !== ''
                ? Uuid::uuid5(Uuid::NAMESPACE_URL, "nexus:lottery-purchase:{$user->id}:{$headerKey}")->toString()
                : null,
        ]);

        if (! $this->filled('drawing_id') && $this->authorize()) {
            $this->merge(['drawing_id' => app(LotteryService::class)->currentDrawing()->id]);
        }
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'idempotency_key.required' => 'Send an Idempotency-Key header with this request so it is safe to retry.',
            'idempotency_key.uuid' => 'The Idempotency-Key header could not be used for this purchase.',
            'drawing_id.exists' => 'This lottery drawing is no longer available. Leave drawing_id out to buy into the current drawing.',
        ];
    }
}
