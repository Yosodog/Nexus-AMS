<?php

namespace App\Http\Requests\API\V1\Staff\Finance\Concerns;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use Ramsey\Uuid\Uuid;

/**
 * Manual disbursements store a UUID so a repeated request cannot pay twice. The website
 * generates it in the form; API callers send an Idempotency-Key header instead, which is
 * turned into a stable UUID for the caller here. A key in the request body is ignored.
 */
trait DerivesIdempotencyKeyFromHeader
{
    protected function prepareForValidation(): void
    {
        $header = trim((string) $this->header(EnsureApiIdempotency::HEADER, ''));

        $this->merge([
            'idempotency_key' => $header === ''
                ? null
                : Uuid::uuid5(
                    Uuid::NAMESPACE_URL,
                    'nexus-api:manual-disbursement:'.$this->user()?->getAuthIdentifier().':'.$header,
                )->toString(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'idempotency_key.required' => 'Send an Idempotency-Key header with this request so it is safe to retry.',
            'account_id.exists' => 'The selected account does not exist.',
            'nation_id.exists' => 'The selected nation does not exist.',
        ];
    }
}
