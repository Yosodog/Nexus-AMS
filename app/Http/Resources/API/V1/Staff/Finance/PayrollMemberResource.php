<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Models\PayrollMember;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A nation on payroll and the grade it is paid at.
 *
 * @mixin PayrollMember
 */
class PayrollMemberResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nation_id' => $this->nation_id,
            'payroll_grade_id' => $this->payroll_grade_id,
            'is_active' => (bool) $this->is_active,
            'nation' => $this->whenLoaded('nation', fn (): ?array => $this->nation === null ? null : [
                'id' => $this->nation->id,
                'nation_name' => $this->nation->nation_name,
                'leader_name' => $this->nation->leader_name,
                'alliance_id' => $this->nation->alliance_id,
                'alliance_name' => $this->nation->relationLoaded('alliance') ? $this->nation->alliance?->name : null,
            ]),
            'grade' => $this->whenLoaded('grade', fn (): ?array => $this->grade === null ? null : [
                'id' => $this->grade->id,
                'name' => $this->grade->name,
                'weekly_amount' => (float) $this->grade->weekly_amount,
                'is_enabled' => (bool) $this->grade->is_enabled,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
