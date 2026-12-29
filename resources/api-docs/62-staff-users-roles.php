<?php

return (static function (): array {
    $user = [
        'id' => 42,
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'nation_id' => 123456,
        'is_admin' => false,
        'disabled' => false,
        'verified_at' => '2026-01-04T18:22:10+00:00',
        'last_active_at' => '2026-12-17T13:58:02+00:00',
        'is_alliance_member' => true,
        'nation' => [
            'id' => 123456,
            'leader_name' => 'Ada',
            'nation_name' => 'Lovelace',
            'alliance_id' => 877,
            'discord' => 'ada',
        ],
        'roles' => [['id' => 3, 'name' => 'Member']],
    ];

    $role = [
        'id' => 5,
        'name' => 'Internal Affairs',
        'protected' => false,
        'permissions' => ['manage-applications', 'view-applications', 'view-members'],
        'users_count' => 2,
    ];

    $userNotes = [
        '`email` is only present if your role has `edit-users`. Without it, `search` does not look at emails either.',
        '`roles` is only present if your role has `view-roles`.',
        'Passwords, two-factor data, verification codes and tokens are never returned.',
    ];

    return [
        'key' => 'staff-users-roles',
        'title' => 'Users and roles',
        'audience' => 'staff',
        'order' => 62,
        'summary' => 'Look up site accounts and the roles that grant staff permissions. Read-only: accounts and roles can only be changed on the website.',
        'endpoints' => [
            'api.v1.staff.users.index' => [
                'summary' => 'List users',
                'description' => 'The admin user directory, most recently active first. By default only enabled accounts are listed.',
                'query' => [
                    'search' => ['type' => 'string', 'description' => 'Matches the user name, the nation\'s Discord handle, or an exact nation ID. Also matches email if your role has `edit-users`.', 'example' => 'ada'],
                    'status' => ['type' => 'string', 'description' => 'Which accounts to list.', 'enum' => ['enabled', 'disabled', 'all'], 'default' => 'enabled'],
                    'verification' => ['type' => 'string', 'description' => 'Filter by whether the account has verified its nation.', 'enum' => ['any', 'verified', 'unverified'], 'default' => 'any'],
                    'is_admin' => ['type' => 'boolean', 'description' => '`1` to list only administrators.'],
                    'alliance_member' => ['type' => 'boolean', 'description' => '`1` to list only users whose nation is in the alliance.'],
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [$user],
                    'links' => ['first' => '…/admin/users?page=1', 'last' => '…/admin/users?page=4', 'prev' => null, 'next' => '…/admin/users?page=2'],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => 25,
                        'total' => 92,
                        'last_page' => 4,
                        'summary' => ['total_users' => 104, 'admins' => 9, 'active_today' => 37],
                    ],
                ],
                'errors' => [
                    '422' => '`status` or `verification` is not one of the listed values, or a boolean filter is not a boolean.',
                ],
                'notes' => [
                    ...$userNotes,
                    '`meta.summary` counts every account on the site, whatever filters you sent.',
                    '`nation` is `null` for an account with no linked or synced nation. `nation.discord` is the Discord handle shown on the nation\'s in-game page.',
                ],
            ],
            'api.v1.staff.users.show' => [
                'summary' => 'Get one user',
                'description' => 'One account with the same fields as the directory. Disabled accounts can be fetched too.',
                'path' => [
                    'user' => ['type' => 'integer', 'description' => 'User ID.', 'example' => 42],
                ],
                'response' => [
                    'data' => [
                        ...$user,
                        'discord_account' => [
                            'discord_id' => '314159265358979323',
                            'discord_username' => 'ada',
                            'linked_at' => '2026-01-04T18:25:00+00:00',
                        ],
                    ],
                ],
                'errors' => [
                    '404' => 'No user has this ID.',
                ],
                'notes' => [
                    ...$userNotes,
                    '`discord_account` is the Discord account the user linked on this site. It is only present if your role has `edit-users` and you would be allowed to open that user\'s edit page: not yourself, not a user with a protected role, and not a user holding a permission you lack. When present it is `null` if nothing is linked.',
                ],
            ],
            'api.v1.staff.roles.index' => [
                'summary' => 'List roles',
                'description' => 'Every role with the permissions it grants and how many users hold it. Protected roles come first, then the rest by name.',
                'query' => [
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [$role],
                    'links' => ['first' => '…/admin/roles?page=1', 'last' => '…/admin/roles?page=1', 'prev' => null, 'next' => null],
                    'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 6, 'last_page' => 1],
                ],
                'notes' => [
                    '`permissions` are the permission names that staff endpoints in this reference ask for.',
                    'A `protected` role cannot be edited or assigned from the website\'s user management.',
                ],
            ],
            'api.v1.staff.roles.show' => [
                'summary' => 'Get one role',
                'description' => 'One role with its permissions and, if you may also view users, the users who hold it.',
                'path' => [
                    'role' => ['type' => 'integer', 'description' => 'Role ID.', 'example' => 5],
                ],
                'response' => [
                    'data' => [
                        ...$role,
                        'users' => [
                            ['id' => 42, 'name' => 'Ada', 'nation_id' => 123456, 'nation_name' => 'Lovelace'],
                            ['id' => 57, 'name' => 'Grace', 'nation_id' => 234567, 'nation_name' => 'Hopper'],
                        ],
                    ],
                ],
                'errors' => [
                    '404' => 'No role has this ID.',
                ],
                'notes' => [
                    '`users` is only present if your role also has `view-users`. It never includes emails.',
                ],
            ],
        ],
    ];
})();
