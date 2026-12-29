<?php

namespace App\Http\Resources\API\V1\Staff\People;

use App\Models\DiscordAccount;
use App\Models\Role;
use App\Models\User;
use App\Services\Admin\UserDirectoryService;
use App\Services\AllianceMembershipService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as the staff user directory shows them. Fields are whitelisted here and never include
 * passwords, two-factor data, verification codes or tokens. `email` needs `edit-users` and
 * `roles` needs `view-roles`, checked against the caller on every request, the same as the
 * directory page.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Set by the detail endpoint when the caller may manage this user, which is what the admin
     * edit page requires before it shows the linked Discord account.
     */
    private bool $includesDiscordAccount = false;

    private ?DiscordAccount $discordAccount = null;

    public function withDiscordAccount(?DiscordAccount $account): static
    {
        $this->includesDiscordAccount = true;
        $this->discordAccount = $account;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $directory = app(UserDirectoryService::class);
        $nation = $this->nation;
        $account = $this->discordAccount;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->when($directory->canViewEmails($viewer), fn (): ?string => $this->email),
            'nation_id' => $this->nation_id === null ? null : (int) $this->nation_id,
            'is_admin' => (bool) $this->is_admin,
            'disabled' => (bool) $this->disabled,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'last_active_at' => $this->last_active_at?->toIso8601String(),
            'is_alliance_member' => $nation !== null && app(AllianceMembershipService::class)->contains($nation->alliance_id),
            'nation' => $nation === null ? null : [
                'id' => $nation->id,
                'leader_name' => $nation->leader_name,
                'nation_name' => $nation->nation_name,
                'alliance_id' => $nation->alliance_id === null ? null : (int) $nation->alliance_id,
                'discord' => $nation->discord,
            ],
            'roles' => $this->when(
                $directory->canViewRoles($viewer) && $this->resource->relationLoaded('roles'),
                fn (): array => $this->roles
                    ->map(fn (Role $role): array => ['id' => $role->id, 'name' => $role->name])
                    ->values()
                    ->all(),
            ),
            'discord_account' => $this->when($this->includesDiscordAccount, fn (): ?array => $account === null ? null : [
                'discord_id' => $account->discord_id,
                'discord_username' => $account->discord_username,
                'linked_at' => $account->linked_at?->toIso8601String(),
            ]),
        ];
    }
}
