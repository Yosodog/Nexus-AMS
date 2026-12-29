<?php

namespace App\Http\Resources\API\V1\Programs;

use App\Models\GrantApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's grant applications, as the grant history page shows it.
 * Staff-only fields (internal note, reviewer) are never included.
 *
 * @mixin GrantApplication
 */
class GrantApplicationResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'grant_id' => (int) $this->grant_id,
            'program_name' => $this->program_name_snapshot,
            'program_version' => $this->program_version_snapshot,
            'status' => $this->status,
            'account_id' => (int) $this->account_id,
            'account' => $this->accountSummary($this->relationLoaded('account') ? $this->account : null),
            'payout_recorded' => $this->hasProgramSnapshot(),
            'payout' => collect(GrantApplication::PAYOUT_COLUMNS)
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
            'decision' => $this->status === 'pending' ? null : [
                'reason_code' => $this->decision_reason_code?->value,
                'reason' => $this->decision_reason_code?->label(),
                'explanation' => $this->memberDecisionExplanation(),
            ],
            'submitted_at' => $this->isoDate($this->submittedAtForHistory()),
            'decided_at' => $this->isoDate($this->decidedAtForHistory()),
            'disbursed_at' => $this->isoDate($this->disbursed_at),
        ];
    }
}
