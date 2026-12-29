<?php

namespace App\Http\Resources\API\V1\Staff\Programs;

use App\Http\Resources\API\V1\Staff\Programs\Concerns\FormatsProgramValues;
use App\Models\DirectDepositEnrollment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A direct deposit enrollment with the fields the admin accounts page lists.
 *
 * @mixin DirectDepositEnrollment
 */
class DirectDepositEnrollmentResource extends JsonResource
{
    use FormatsProgramValues;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->account;
        $owner = $account?->user;
        $offshore = $this->offshore;

        return [
            'id' => $this->id,
            'nation_id' => (int) $this->nation_id,
            'status' => $this->disenrollment_requested_at ? 'disenrollment_pending' : 'active',
            'alliance_id' => $this->alliance_id,
            'offshore' => $offshore === null ? null : [
                'id' => $offshore->id,
                'name' => $offshore->name,
            ],
            'account' => $account === null ? null : [
                'id' => $account->id,
                'name' => $account->name,
            ],
            'owner' => $owner === null ? null : [
                'id' => $owner->id,
                'name' => $owner->name,
            ],
            'enrolled_at' => $this->iso($this->enrolled_at),
            'disenrollment_requested_at' => $this->iso($this->disenrollment_requested_at),
        ];
    }
}
