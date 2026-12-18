<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Models\AccountStatementExport;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A queued CSV export of an account statement. The storage path is never exposed.
 *
 * @mixin AccountStatementExport
 */
class AccountStatementExportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = $this->isAvailable();

        return [
            'id' => $this->public_id,
            'account_id' => (int) $this->account_id,
            'status' => $this->status,
            'filters' => [
                'from' => $this->filters['from'] ?? null,
                'to' => $this->filters['to'] ?? null,
                'type' => $this->filters['type'] ?? null,
                'status' => $this->filters['status'] ?? null,
            ],
            'row_count' => $this->row_count,
            'failure_message' => $this->failure_message,
            'download_available' => $available,
            'download_url' => $available
                ? route('api.v1.account-statements.exports.download', ['statementExport' => $this->public_id])
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'failed_at' => $this->failed_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
