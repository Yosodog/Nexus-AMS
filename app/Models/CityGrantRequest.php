<?php

namespace App\Models;

use App\Enums\GrantRepaymentProgram;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CityGrantRequest extends Model
{
    /**
     * @var string[]
     */
    protected $fillable = [
        'city_number',
        'grant_amount',
        'nation_id',
        'account_id',
        'status',
        'pending_key',
        'approved_at',
        'denied_at',
        'stay_until',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'stay_until' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo
     */
    public function nation()
    {
        return $this->belongsTo(Nation::class, 'nation_id', 'id');
    }

    /**
     * @return HasMany<GrantRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(GrantRepayment::class, 'source_id')
            ->where('program', GrantRepaymentProgram::CityGrant->value);
    }
}
