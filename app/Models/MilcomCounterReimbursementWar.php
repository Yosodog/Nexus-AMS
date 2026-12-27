<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ties a war to the one counter that may reimburse its losses.
 */
class MilcomCounterReimbursementWar extends Model
{
    protected $guarded = [];

    public function reimbursement(): BelongsTo
    {
        return $this->belongsTo(MilcomCounterReimbursement::class, 'reimbursement_id');
    }

    public function operation(): BelongsTo
    {
        return $this->belongsTo(MilcomOperation::class, 'operation_id');
    }
}
