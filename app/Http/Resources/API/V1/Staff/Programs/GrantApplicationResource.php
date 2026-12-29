<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\GrantApplication;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A grant application as staff see it. The internal note is only shown to staff who manage grants,
 * the same boundary the admin page keeps.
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
        $hasSnapshot = $this->hasProgramSnapshot();
        $payoutSource = $hasSnapshot ? $this->resource : $this->grant;
        $reviewer = $this->reviewer;
        $account = $this->account;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'grant_id' => $this->grant_id,
            'program_name' => $this->program_name_snapshot,
            'program_version' => $this->program_version_snapshot,
            'nation_id' => (int) $this->nation_id,
            'nation' => $this->nationSummary($this->nation),
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
            'payout_source' => $hasSnapshot ? 'application' : 'current_grant',
            'payout' => $payoutSource === null ? null : collect(GrantApplication::PAYOUT_COLUMNS)
                ->mapWithKeys(fn (string $resource): array => [$resource => (int) ($payoutSource->{$resource} ?? 0)])
                ->all(),
            'decision' => [
                'reason_code' => $this->decision_reason_code?->value,
                'reason_label' => $this->decision_reason_code?->label(),
                'explanation' => $this->decision_explanation,
                'internal_note' => $this->when(
                    $request->user()?->can('manage-grants') ?? false,
                    fn (): ?string => $this->decision_internal_note,
                ),
                'reviewer' => $reviewer === null ? null : [
                    'id' => $reviewer->id,
                    'name' => $reviewer->name,
                ],
            ],
            'submitted_at' => $this->iso($this->submittedAtForHistory()),
            'decided_at' => $this->iso($this->decidedAtForHistory()),
            'approved_at' => $this->iso($this->approved_at),
            'denied_at' => $this->iso($this->denied_at),
            'disbursed_at' => $this->iso($this->disbursed_at),
            'created_at' => $this->iso($this->created_at),
        ];
    }
}
