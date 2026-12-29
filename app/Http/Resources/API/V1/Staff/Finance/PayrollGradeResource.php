<?php

namespace App\Http\Resources\API\V1\Staff\Finance;

use App\Models\PayrollGrade;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payroll grade: a named weekly salary.
 *
 * @mixin PayrollGrade
 */
class PayrollGradeResource extends JsonResource
{
    private ?string $dailyAmount = null;

    /**
     * Attach the weekly amount split over seven days, as payroll pays it.
     */
    public function withDailyAmount(?string $dailyAmount): static
    {
        $this->dailyAmount = $dailyAmount;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'weekly_amount' => (float) $this->weekly_amount,
            'daily_amount' => $this->dailyAmount === null ? null : (float) $this->dailyAmount,
            'is_enabled' => (bool) $this->is_enabled,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
