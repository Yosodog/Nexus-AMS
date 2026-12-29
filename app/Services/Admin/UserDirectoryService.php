<?php

namespace App\Services\Admin;

use App\Models\User;
use App\Services\AllianceMembershipService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The staff user directory: which users a viewer may list, how they are filtered, and which
 * columns the viewer's permissions allow to be read. Shared by the admin page and the API so
 * the email and role boundaries cannot drift apart.
 */
class UserDirectoryService
{
    /**
     * @return array{search: string, status: string, is_admin: bool, alliance_member: bool, verification: string}
     */
    public function filtersFrom(Request $request): array
    {
        $search = trim((string) $request->query('search', ''));
        $status = $request->query('status', 'enabled');
        $verification = $request->query('verification', 'any');

        $status = in_array($status, ['enabled', 'disabled', 'all'], true) ? $status : 'enabled';
        $verification = in_array($verification, ['any', 'verified', 'unverified'], true) ? $verification : 'any';

        return [
            'search' => $search,
            'status' => $status,
            'is_admin' => $request->boolean('is_admin'),
            'alliance_member' => $request->boolean('alliance_member'),
            'verification' => $verification,
        ];
    }

    /**
     * @return array{total_users: int, admins: int, active_today: int}
     */
    public function stats(): array
    {
        $statsQuery = User::query();

        return [
            'total_users' => (clone $statsQuery)->count(),
            'admins' => (clone $statsQuery)->where('is_admin', true)->count(),
            'active_today' => (clone $statsQuery)->whereNotNull('last_active_at')->where('last_active_at', '>=', now()->subDay())->count(),
        ];
    }

    public function canViewEmails(User $actor): bool
    {
        return $actor->can('edit-users');
    }

    public function canViewRoles(User $actor): bool
    {
        return $actor->can('view-roles');
    }

    /**
     * Users as the directory shows them to this viewer. Emails are only selected for viewers
     * who may edit users, and role assignments are only loaded for viewers who may view roles.
     *
     * @return Builder<User>
     */
    public function baseQuery(User $actor): Builder
    {
        $userColumns = [
            'id',
            'name',
            'nation_id',
            'is_admin',
            'disabled',
            'verified_at',
            'last_active_at',
        ];

        if ($this->canViewEmails($actor)) {
            $userColumns[] = 'email';
        }

        return User::query()
            ->select($userColumns)
            ->without('roles')
            ->with('nation')
            ->when($this->canViewRoles($actor), fn ($query) => $query->with('roles'));
    }

    /**
     * The filtered directory, most recently active first.
     *
     * @param  array{search: string, status: string, is_admin: bool, alliance_member: bool, verification: string}  $filters
     * @return Builder<User>
     */
    public function directoryQuery(User $actor, array $filters): Builder
    {
        $canViewEmails = $this->canViewEmails($actor);
        $usersQuery = $this->baseQuery($actor)->latest('last_active_at');

        if ($filters['search'] !== '') {
            $usersQuery->where(function ($query) use ($canViewEmails, $filters) {
                $searchTerm = '%'.$filters['search'].'%';

                $query->where('name', 'like', $searchTerm);

                if ($canViewEmails) {
                    $query->orWhere('email', 'like', $searchTerm);
                }

                $query->orWhereHas('nation', fn ($nationQuery) => $nationQuery->where('discord', 'like', $searchTerm));

                if (is_numeric($filters['search'])) {
                    $query->orWhere('nation_id', (int) $filters['search']);
                }
            });
        }

        if ($filters['status'] === 'enabled') {
            $usersQuery->where('disabled', false);
        } elseif ($filters['status'] === 'disabled') {
            $usersQuery->where('disabled', true);
        }

        if ($filters['is_admin']) {
            $usersQuery->where('is_admin', true);
        }

        if ($filters['alliance_member']) {
            $allianceIds = app(AllianceMembershipService::class)->getAllianceIds();

            if ($allianceIds->isEmpty()) {
                $usersQuery->whereRaw('0 = 1');
            } else {
                $usersQuery->whereHas('nation', fn ($nationQuery) => $nationQuery->whereIn('alliance_id', $allianceIds));
            }
        }

        if ($filters['verification'] === 'verified') {
            $usersQuery->whereNotNull('verified_at');
        } elseif ($filters['verification'] === 'unverified') {
            $usersQuery->whereNull('verified_at');
        }

        return $usersQuery;
    }
}
