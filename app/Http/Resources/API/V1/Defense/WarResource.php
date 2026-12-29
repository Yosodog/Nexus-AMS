<?php

namespace App\Http\Resources\API\V1\Defense;

use App\Models\War;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Throwable;

/**
 * One of the caller's own active wars, as the war aid and blockade relief pages list them.
 *
 * @mixin War
 */
class WarResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'date' => self::isoDate($this->date),
            'war_type' => $this->war_type,
            'reason' => $this->reason,
            'turns_left' => (int) $this->turns_left,
            'att_id' => (int) $this->att_id,
            'def_id' => (int) $this->def_id,
            'naval_blockade' => $this->naval_blockade === null ? null : (int) $this->naval_blockade,
            'attacker' => NationSummary::from($this->attacker),
            'defender' => NationSummary::from($this->defender),
        ];
    }

    public static function isoDate(mixed $value): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toIso8601String();
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }
}
