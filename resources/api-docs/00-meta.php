<?php

return [
    'key' => 'meta',
    'title' => 'Token and API description',
    'audience' => 'member',
    'order' => 0,
    'summary' => 'Check what your token can do and download a machine-readable description of the whole API. These need a valid token but no scope.',
    'endpoints' => [
        'api.v1.meta.token' => [
            'summary' => 'Inspect the current token',
            'description' => 'Call this first when building a tool: it tells you whose token it is, which scopes it carries, when it expires, and whether the site allows token writes and dangerous endpoints.',
            'response' => [
                'data' => [
                    'type' => 'personal_access_token',
                    'name' => 'My spreadsheet sync',
                    'scopes' => ['accounts:read', 'loans:read'],
                    'legacy' => false,
                    'created_at' => '2026-12-17T14:03:11+00:00',
                    'expires_at' => null,
                    'user' => ['id' => 42, 'name' => 'Ada', 'nation_id' => 123456, 'is_admin' => false],
                    'site' => ['token_access' => 'enabled', 'dangerous_endpoints_enabled' => false],
                ],
            ],
            'notes' => [
                '`legacy: true` means the token was created before scopes existed. It works only on the endpoints that existed then; create a new token to use anything newer.',
                '`site.token_access` is `enabled`, `read_only` or `disabled`.',
            ],
        ],
        'api.v1.meta.openapi' => [
            'summary' => 'Download the OpenAPI document',
            'description' => 'Returns every endpoint on this page as an OpenAPI 3.1 document. Import it into Postman or Insomnia, or feed it to a client generator.',
            'response' => ['openapi' => '3.1.0', 'info' => ['title' => 'Nexus API', 'version' => 'v1'], 'paths' => ['/me' => ['get' => ['summary' => 'Get your profile']]]],
        ],
    ],
];
