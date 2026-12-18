<?php

namespace App\Http\Controllers\API\V1\Staff\Finance\Concerns;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Services\Finance\FinanceActionResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Ramsey\Uuid\Uuid;

trait RespondsWithFinanceResults
{
    /**
     * Machine-readable codes for the refusals the staff bank services report.
     *
     * @var array<string, string>
     */
    private const REFUSAL_CODES = [
        'reconciliation' => 'reconciliation_required',
        'refunded' => 'already_refunded',
        'processing' => 'already_processing',
        'sent' => 'already_sent',
        'denied' => 'already_denied',
        'account-missing' => 'account_missing',
        'not-pending' => 'not_pending',
        'missing' => 'transaction_missing',
        'duplicate-bank-record' => 'duplicate_bank_record',
    ];

    /**
     * Turn a refused bank action into the API error body, with the same message the admin page shows.
     */
    protected function refused(FinanceActionResult $result): JsonResponse
    {
        return $this->fail($result->message, self::REFUSAL_CODES[$result->code] ?? 'request_rejected');
    }

    /**
     * A database-safe idempotency key for this caller, endpoint and request body, built from the
     * Idempotency-Key header. Null when the header is absent.
     */
    protected function durableIdempotencyKey(Request $request): ?string
    {
        $header = trim((string) $request->header(EnsureApiIdempotency::HEADER, ''));

        if ($header === '') {
            return null;
        }

        return 'api:'.hash('sha256', implode('|', [
            (string) $request->user()?->getAuthIdentifier(),
            $request->method(),
            $request->path(),
            hash('sha256', (string) $request->getContent()),
            $header,
        ]));
    }

    /**
     * The same key as a UUID, for records that store their request identifier in a UUID column.
     */
    protected function durableIdempotencyUuid(Request $request): ?string
    {
        $key = $this->durableIdempotencyKey($request);

        return $key === null ? null : Uuid::uuid5(Uuid::NAMESPACE_URL, $key)->toString();
    }
}
