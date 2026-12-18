<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Models\Account;
use App\Models\MemberTransfer;
use App\Models\Nation;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A transfer between two members, seen by one of the two.
 *
 * @mixin MemberTransfer
 */
class MemberTransferResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $callerNationId = (int) $request->user()?->nation_id;

        return [
            'id' => $this->id,
            'status' => $this->status,
            'direction' => (int) $this->to_nation_id === $callerNationId ? 'incoming' : 'outgoing',
            'from' => $this->party((int) $this->from_nation_id, $this->fromNation, (int) $this->from_account_id, $this->fromAccount),
            'to' => $this->party((int) $this->to_nation_id, $this->toNation, (int) $this->to_account_id, $this->toAccount),
            'resources' => collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(),
            'declined_at' => $this->declined_at?->toIso8601String(),
            'canceled_at' => $this->canceled_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{nation_id: int, nation_name: ?string, leader_name: ?string, account_id: int, account_name: ?string}
     */
    private function party(int $nationId, ?Nation $nation, int $accountId, ?Account $account): array
    {
        return [
            'nation_id' => $nationId,
            'nation_name' => $nation?->nation_name,
            'leader_name' => $nation?->leader_name,
            'account_id' => $accountId,
            'account_name' => $account?->name,
        ];
    }
}
