<?php

namespace App\Http\Resources\Api\V1\Member;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user as the public API shows them. Only whitelisted fields are exposed.
 *
 * @mixin User
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $nation = $this->nation;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'nation_id' => $this->nation_id,
            'is_admin' => (bool) $this->is_admin,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'last_active_at' => $this->last_active_at?->toIso8601String(),
            'mfa_enabled' => $this->hasEnabledTwoFactorAuthentication(),
            'nation' => $nation === null ? null : [
                'id' => $nation->id,
                'nation_name' => $nation->nation_name,
                'leader_name' => $nation->leader_name,
                'alliance_id' => $nation->alliance_id,
                'alliance_position' => $nation->alliance_position,
                'num_cities' => $nation->num_cities,
                'score' => $nation->score === null ? null : (float) $nation->score,
            ],
            'roles' => $this->roles->map(fn ($role): array => [
                'id' => $role->id,
                'name' => $role->name,
            ])->values(),
            'permissions' => $this->is_admin
                ? $this->roles->loadMissing('permissions')
                    ->flatMap(fn ($role) => $role->permissions->pluck('permission'))
                    ->unique()
                    ->sort()
                    ->values()
                : [],
        ];
    }
}
