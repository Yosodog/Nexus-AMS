<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Models\Role;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A role and the permissions it grants. `users` is only present when the controller loaded the
 * assigned users, which it does only for callers who also hold `view-users`. Emails are never included.
 *
 * @mixin Role
 */
class RoleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'protected' => (bool) $this->protected,
            'permissions' => $this->permissions->pluck('permission')->values()->all(),
            'users_count' => (int) $this->users_count,
            'users' => $this->when(
                $viewer->can('view-users') && $this->resource->relationLoaded('users'),
                fn (): array => $this->users
                    ->map(fn (User $user): array => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'nation_id' => $user->nation_id === null ? null : (int) $user->nation_id,
                        'nation_name' => $user->nation?->nation_name,
                    ])
                    ->values()
                    ->all(),
            ),
        ];
    }
}
