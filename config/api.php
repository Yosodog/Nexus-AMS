<?php

/*
|--------------------------------------------------------------------------
| Public API (personal access tokens)
|--------------------------------------------------------------------------
|
| Scopes are the abilities a personal access token can carry. A scope never
| grants more than the token owner can already do: staff endpoints also check
| the owner's live role permissions on every request.
|
*/

return [
    'version' => 'v1',

    'max_tokens_per_user' => (int) env('API_MAX_TOKENS_PER_USER', 10),

    'rate_limits' => [
        // Requests per minute for one user, shared across all of their tokens.
        'token_per_minute' => (int) env('API_TOKEN_REQUESTS_PER_MINUTE', 120),
        // Non-GET requests per minute for one user, shared across all of their tokens.
        'token_writes_per_minute' => (int) env('API_TOKEN_WRITES_PER_MINUTE', 20),
        // First-party browser sessions calling the same endpoints.
        'session_per_minute' => (int) env('API_SESSION_REQUESTS_PER_MINUTE', 600),
        'ip_per_minute' => (int) env('API_IP_REQUESTS_PER_MINUTE', 600),
    ],

    'idempotency' => [
        'ttl_hours' => (int) env('API_IDEMPOTENCY_TTL_HOURS', 24),
    ],

    'pagination' => [
        'default_per_page' => 25,
        'max_per_page' => 100,
    ],

    /*
    | The scope that unlocks endpoints marked dangerous. It only works while an
    | administrator has enabled dangerous API endpoints in admin settings.
    */
    'dangerous_scope' => 'staff-finance:payouts',

    'scopes' => [
        'profile:read' => [
            'audience' => 'member',
            'label' => 'Profile (read)',
            'description' => 'Read your user, nation, roles and dashboard summary.',
        ],
        'accounts:read' => [
            'audience' => 'member',
            'label' => 'Accounts (read)',
            'description' => 'Read your accounts, transactions, member transfers and statements.',
        ],
        'accounts:write' => [
            'audience' => 'member',
            'label' => 'Accounts (write)',
            'description' => 'Create and delete accounts, request deposits, move money between accounts, withdraw to your nation and manage auto-withdraw.',
        ],
        'loans:read' => [
            'audience' => 'member',
            'label' => 'Loans (read)',
            'description' => 'Read your loans and payment schedule.',
        ],
        'loans:write' => [
            'audience' => 'member',
            'label' => 'Loans (write)',
            'description' => 'Apply for loans and make repayments.',
        ],
        'grants:read' => [
            'audience' => 'member',
            'label' => 'Grants (read)',
            'description' => 'Read available grants, city grants and your grant history.',
        ],
        'grants:write' => [
            'audience' => 'member',
            'label' => 'Grants (write)',
            'description' => 'Apply for grants and city grants.',
        ],
        'programs:read' => [
            'audience' => 'member',
            'label' => 'Programs (read)',
            'description' => 'Read your direct deposit, growth circle and MMR assistant enrollment.',
        ],
        'programs:write' => [
            'audience' => 'member',
            'label' => 'Programs (write)',
            'description' => 'Enroll in or leave direct deposit and growth circles, and change MMR assistant settings.',
        ],
        'market:read' => [
            'audience' => 'member',
            'label' => 'Market and lottery (read)',
            'description' => 'Read alliance market prices, trade price averages and lottery status.',
        ],
        'market:write' => [
            'audience' => 'member',
            'label' => 'Market and lottery (write)',
            'description' => 'Sell resources to the alliance market and buy lottery tickets.',
        ],
        'audits:read' => [
            'audience' => 'member',
            'label' => 'Audits (read)',
            'description' => 'Read your audit results and build recommendation.',
        ],
        'audits:write' => [
            'audience' => 'member',
            'label' => 'Audits (write)',
            'description' => 'Acknowledge or snooze audit results and regenerate your build recommendation.',
        ],
        'defense:read' => [
            'audience' => 'member',
            'label' => 'Defense (read)',
            'description' => 'Use the raid finder, counter finder, simulators, war stats and leaderboards, and read your war aid, rebuilding, intel and blockade relief requests.',
        ],
        'defense:write' => [
            'audience' => 'member',
            'label' => 'Defense (write)',
            'description' => 'Claim raid targets, request war aid, rebuilding and blockade relief, and submit intel reports.',
        ],
        'alerts:read' => [
            'audience' => 'member',
            'label' => 'Alerts (read)',
            'description' => 'Read your alert subscriptions and alert activity.',
        ],
        'alerts:write' => [
            'audience' => 'member',
            'label' => 'Alerts (write)',
            'description' => 'Create, change and delete your alert subscriptions.',
        ],
        'directory:read' => [
            'audience' => 'member',
            'label' => 'Directory (read)',
            'description' => 'Look up synced nations and alliances.',
        ],

        'staff-people:read' => [
            'audience' => 'staff',
            'label' => 'People (read)',
            'description' => 'Read members, users, roles, applications and recruitment.',
        ],
        'staff-people:write' => [
            'audience' => 'staff',
            'label' => 'People (write)',
            'description' => 'Manage member inactivity exceptions, applications and recruitment messages.',
        ],
        'staff-finance:read' => [
            'audience' => 'staff',
            'label' => 'Bank (read)',
            'description' => 'Read member accounts, withdrawals, offshores, taxes, finance reports and payroll.',
        ],
        'staff-finance:write' => [
            'audience' => 'staff',
            'label' => 'Bank (write)',
            'description' => 'Freeze and unfreeze accounts, deny withdrawals, refresh offshore balances and cancel member transfers.',
        ],
        'staff-finance:payouts' => [
            'audience' => 'staff',
            'dangerous' => true,
            'label' => 'Payouts and balance changes (dangerous)',
            'description' => 'Needed on top of the area\'s write scope for anything that pays out or changes what is owed: approving withdrawals, grants, city grants, loans, war aid and rebuilding, manual disbursements, balance adjustments, refunds, offshore moves, loan edits, payroll changes, direct deposit tax rates and alliance market prices. Only works while an administrator has enabled dangerous API endpoints.',
        ],
        'staff-programs:read' => [
            'audience' => 'staff',
            'label' => 'Aid programs (read)',
            'description' => 'Read grants, city grants, loans, direct deposit, growth circles, MMR, market and lottery administration.',
        ],
        'staff-programs:write' => [
            'audience' => 'staff',
            'label' => 'Aid programs (write)',
            'description' => 'Deny grant and loan requests and manage grants, city grants, direct deposit brackets, growth circles, MMR tiers and the market. Approving a request, changing direct deposit brackets and changing the market also need the payouts scope.',
        ],
        'staff-military:read' => [
            'audience' => 'staff',
            'label' => 'Military (read)',
            'description' => 'Read wars, raids, war aid, rebuilding, spy campaigns and military operations.',
        ],
        'staff-military:write' => [
            'audience' => 'staff',
            'label' => 'Military (write)',
            'description' => 'Manage raids, rebuilding tiers, spy campaigns and military operations, and deny war aid and rebuilding requests. Approving a request also needs the payouts scope.',
        ],
        'staff-oversight:read' => [
            'audience' => 'staff',
            'label' => 'Oversight (read)',
            'description' => 'Read audits, audit rules, the staff work queue and audit logs.',
        ],
        'staff-oversight:write' => [
            'audience' => 'staff',
            'label' => 'Oversight (write)',
            'description' => 'Run audits, send audit reminders and manage audit rules and remediation.',
        ],
        'staff-content:read' => [
            'audience' => 'staff',
            'label' => 'Custom pages (read)',
            'description' => 'Read custom pages and their versions.',
        ],
        'staff-content:write' => [
            'audience' => 'staff',
            'label' => 'Custom pages (write)',
            'description' => 'Create, edit, publish and unpublish custom pages.',
        ],
    ],

    /*
    | Tokens created before scopes existed carry the "*" ability. They keep
    | working on the endpoints that existed then and nothing newer. Patterns
    | are matched against route names.
    */
    'legacy_wildcard_routes' => [
        'api.v1.user',
        'api.v1.nations.profitability',
        'api.v1.accounts.index',
        'api.v1.accounts.deposit-requests.store',
        'api.v1.trade-prices.average-24h',
        'api.v1.simulators.*',
        'api.v1.staff.members.index',
        'api.raid-finder.*',
        'api.milcom.*',
        'api.v1.meta.*',
    ],
];
