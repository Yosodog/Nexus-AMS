<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MilcomCounterReimbursement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payment_number' => 'integer',
            'gasoline' => 'float',
            'munitions' => 'float',
            'steel' => 'float',
            'aluminum' => 'float',
            'resources_cost' => 'float',
            'unit_loss_cost' => 'float',
            'infra_loss_cost' => 'float',
            'total_cost' => 'float',
            'steel_price' => 'float',
            'aluminum_price' => 'float',
            'meta' => 'array',
        ];
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(MilcomOperation::class, 'operation_id');
    }

    public function nation(): BelongsTo
    {
        return $this->belongsTo(Nation::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class)->withTrashed();
    }

    public function manualTransaction(): BelongsTo
    {
        return $this->belongsTo(ManualTransaction::class);
    }

    public function reimbursedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reimbursed_by');
    }

    public function wars(): HasMany
    {
        return $this->hasMany(MilcomCounterReimbursementWar::class, 'reimbursement_id');
    }
}
