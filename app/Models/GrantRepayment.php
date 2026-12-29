<?php

namespace App\Models;

use App\Enums\DepartureDetection;
use App\Enums\GrantRepaymentProgram;
use App\Enums\GrantRepaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A grant a former member was flagged to pay back because they left before its "stay until" date.
 *
 * @property GrantRepaymentProgram $program
 * @property GrantRepaymentStatus $status
 * @property DepartureDetection $detected_by
 * @property array<string, int> $amounts
 * @property Carbon $granted_at
 * @property Carbon $stay_until
 * @property Carbon $detected_at
 * @property Carbon|null $resolved_at
 */
class GrantRepayment extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'nation_id',
        'leader_name',
        'nation_name',
        'program',
        'source_id',
        'label',
        'amounts',
        'granted_at',
        'stay_until',
        'detected_by',
        'detected_at',
        'status',
        'active_key',
        'resolved_by_user_id',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nation_id' => 'integer',
            'source_id' => 'integer',
            'program' => GrantRepaymentProgram::class,
            'status' => GrantRepaymentStatus::class,
            'detected_by' => DepartureDetection::class,
            'amounts' => 'array',
            'active_key' => 'integer',
            'granted_at' => 'datetime',
            'stay_until' => 'datetime',
            'detected_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * The nation is kept when it is deleted in game, because the debt still needs a decision.
     */
    public function nation(): BelongsTo
    {
        return $this->belongsTo(Nation::class, 'nation_id')->withTrashed();
    }

    public function resolver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_user_id');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeOutstanding(Builder $query): void
    {
        $query->where('status', GrantRepaymentStatus::Outstanding->value);
    }
}
