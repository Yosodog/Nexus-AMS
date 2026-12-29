<?php

namespace App\Services\Admin;

use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;

/**
 * Read side of role administration, shared by the admin pages and the API.
 */
class RoleDirectoryService
{
    /**
     * Roles with their permissions and member counts, protected roles first.
     *
     * @return Builder<Role>
     */
    public function rolesQuery(): Builder
    {
        return Role::with([
            'permissions' => fn ($query) => $query->orderBy('permission'),
        ])
            ->withCount('users')
            ->orderBy('protected', 'desc')
            ->orderBy('name');
    }

    /**
     * Load the users holding a role. Callers must first confirm the viewer may view users.
     * Only the name and nation are selected; emails are never read.
     */
    public function loadAssignedUsers(Role $role): Role
    {
        return $role->load([
            'users' => fn ($query) => $query
                ->without('roles')
                ->select('users.id', 'users.name', 'users.nation_id')
                ->orderBy('name'),
            'users.nation:id,nation_name,flag',
        ]);
    }
}
