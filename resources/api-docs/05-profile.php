<?php

return [
    'key' => 'profile',
    'title' => 'Profile',
    'audience' => 'member',
    'order' => 5,
    'summary' => 'Who the token belongs to: the user, their nation, roles and permissions.',
    'endpoints' => [
        'api.v1.profile.show' => [
            'summary' => 'Get your profile',
            'description' => 'Returns the user the token belongs to, their linked nation, their roles and, for staff, the role permissions that decide which staff endpoints they can call.',
            'response' => [
                'data' => [
                    'id' => 42,
                    'name' => 'Ada',
                    'nation_id' => 123456,
                    'is_admin' => false,
                    'verified_at' => '2026-01-04T18:22:10+00:00',
                    'last_active_at' => '2026-12-17T13:58:02+00:00',
                    'mfa_enabled' => true,
                    'nation' => [
                        'id' => 123456,
                        'nation_name' => 'Lovelace',
                        'leader_name' => 'Ada',
                        'alliance_id' => 877,
                        'alliance_position' => 'MEMBER',
                        'num_cities' => 21,
                        'score' => 3541.25,
                    ],
                    'roles' => [['id' => 3, 'name' => 'Member']],
                    'permissions' => [],
                ],
            ],
            'notes' => ['`permissions` is empty for non-staff accounts.'],
        ],
        'api.v1.user' => [
            'summary' => 'Get your user (older format)',
            'description' => 'The original profile endpoint. It returns the raw user record and is kept so existing tools keep working. New tools should use `GET /me`.',
            'response' => ['id' => 42, 'name' => 'Ada', 'nation_id' => 123456, 'is_admin' => 0, 'roles' => []],
        ],
    ],
];
