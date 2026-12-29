<?php

namespace App\Http\Resources\API\V1\Accounts;

use App\Models\Account;
use App\Services\PWHelperService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One of the caller's bank accounts.
 *
 * @mixin Account
 */
class AccountResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'nation_id' => $this->nation_id,
            'frozen' => (bool) $this->frozen,
            'balances' => collect(PWHelperService::resources())
                ->mapWithKeys(fn (string $resource): array => [$resource => (float) $this->{$resource}])
                ->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
