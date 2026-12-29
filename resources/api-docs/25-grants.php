<?php

$zero = [
    'money' => 0, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
    'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0,
];

$grant = [
    'id' => 3,
    'slug' => 'new-member-starter',
    'name' => 'New member starter',
    'description' => 'A one-time boost for members who have just joined.',
    'is_one_time' => true,
    'payout' => [...$zero, 'money' => 2500000, 'food' => 10000],
];

$application = [
    'id' => 214,
    'grant_id' => 3,
    'program_name' => 'New member starter',
    'program_version' => 2,
    'status' => 'pending',
    'account_id' => 12,
    'account' => ['id' => 12, 'name' => 'Primary'],
    'payout_recorded' => true,
    'payout' => [...$zero, 'money' => 2500000, 'food' => 10000],
    'decision' => null,
    'submitted_at' => '2026-12-17T14:03:11+00:00',
    'decided_at' => null,
    'disbursed_at' => null,
];

$deniedApplication = [
    ...$application,
    'id' => 198,
    'grant_id' => 5,
    'program_name' => 'Project grant',
    'program_version' => 1,
    'status' => 'denied',
    'payout' => [...$zero, 'money' => 8000000],
    'decision' => [
        'reason_code' => 'eligibility_not_met',
        'reason' => 'Eligibility requirements not met',
        'explanation' => 'You need 10 cities before this grant opens to you.',
    ],
    'submitted_at' => '2026-11-30T19:12:44+00:00',
    'decided_at' => '2026-12-01T08:02:10+00:00',
];

$cityGrant = [
    'id' => 9,
    'city_number' => 22,
    'description' => 'Covers the full cost of city 22.',
    'grant_percent' => 100,
    'estimated_amount' => 61250000,
    'requirements_valid' => true,
    'requirements' => ['Has all of Urban Planning projects'],
    'is_next' => true,
];

$cityGrantRequest = [
    'id' => 77,
    'city_number' => 22,
    'grant_amount' => 61250000,
    'status' => 'pending',
    'account_id' => 12,
    'requested_at' => '2026-12-17T14:03:11+00:00',
    'approved_at' => null,
    'denied_at' => null,
];

$grantSlug = ['grant' => ['type' => 'string', 'description' => 'The grant\'s `slug`, from `GET /grants`.', 'example' => 'new-member-starter']];
$page = [
    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
];
$accountBody = static fn (string $what): array => [
    'account_id' => ['type' => 'integer', 'required' => true, 'description' => "One of your accounts. {$what}", 'example' => 12],
];

return [
    'key' => 'grants',
    'title' => 'Grants and city grants',
    'audience' => 'member',
    'order' => 25,
    'summary' => 'Grants are payouts the alliance offers to members who meet a program\'s requirements. City grants pay toward your next city. You apply, staff review, and an approved grant is paid into the account you chose.',
    'endpoints' => [
        'api.v1.grants.index' => [
            'summary' => 'List available grants',
            'description' => 'The grant programs that are open right now, by name. This is the list the website shows in its menu. A nation that is not in the alliance gets an empty list.',
            'query' => $page,
            'response' => [
                'data' => [$grant],
                'links' => ['first' => '…/grants?page=1', 'last' => '…/grants?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1],
            ],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`payout` is what an approved application pays: money and resource amounts.',
                '`description` is written by staff in Markdown.',
                'The list does not say whether you qualify. Ask `GET /grants/{grant}` for that.',
            ],
        ],
        'api.v1.grants.show' => [
            'summary' => 'Get one grant and your eligibility',
            'description' => 'One open grant with its requirements in plain words and a check of your nation against them.',
            'path' => $grantSlug,
            'response' => [
                'data' => [
                    ...$grant,
                    'requirements' => ['City count <= 10', 'Alliance position is one of Member, Officer'],
                    'eligibility' => ['passes' => true, 'failures' => []],
                    'already_received' => false,
                    'application' => ['can_apply' => true, 'blocked_by' => []],
                ],
            ],
            'errors' => ['404' => 'There is no open grant with this slug. Disabled grants are not shown.'],
            'notes' => [
                '`eligibility` only covers the grant\'s own requirements. `application.can_apply` is the full answer: it also accounts for a pending application, a one-time grant you already received, and alliance membership. `application.blocked_by` lists the reasons an application would be refused right now.',
                '`already_received` is true once an application of yours for this grant was approved.',
                'Your nation data comes from the last sync with the game, so a change you just made in game may take a little while to count.',
            ],
        ],
        'api.v1.grants.applications.index' => [
            'summary' => 'List your grant applications',
            'description' => 'Every grant application your nation has made, newest first, with the decision and the payout that was recorded when you applied.',
            'query' => $page,
            'response' => [
                'data' => [$application, $deniedApplication],
                'links' => ['first' => '…/grants/applications?page=1', 'last' => '…/grants/applications?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 2, 'total' => 2],
            ],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`status` is `pending`, `approved` or `denied`.',
                '`program_name`, `program_version` and `payout` are a snapshot from the moment you applied, so later changes to the grant do not change them. Applications from before snapshots existed have `payout_recorded: false`, and their `payout` is all zeros.',
                '`decision` is `null` while the application is pending. `decision.explanation` is the reviewer\'s message to you, or standard guidance for the reason when they left none.',
                'City grant requests are not in this list. They are under `GET /city-grants`.',
            ],
        ],
        'api.v1.grants.applications.store' => [
            'summary' => 'Apply for a grant',
            'description' => 'Submits an application for staff to review. Nothing is paid yet: when staff approve it, the grant\'s payout goes into the account you name here.',
            'path' => $grantSlug,
            'body' => $accountBody('An approved grant is paid into it.'),
            'response' => ['data' => $application],
            'errors' => [
                '404' => 'There is no grant with this slug.',
                '422' => 'The grant is disabled or the account is not yours (`code: request_rejected`), you already have a pending application for this grant, you already received this one-time grant, your nation is not a full member of the alliance, or your nation does not meet the requirements. The message says which.',
                '429' => 'Too many grant and city grant requests from your nation in the last minute.',
            ],
            'notes' => [
                'One pending application per grant at a time.',
                'Check `GET /grants/{grant}` first: `application.blocked_by` lists the same reasons this endpoint would refuse with.',
            ],
        ],
        'api.v1.city-grants.index' => [
            'summary' => 'Get city grants and your requests',
            'description' => 'The city grant tiers, which one applies to your next city, whether you qualify for it, and every city grant request you have made.',
            'response' => [
                'data' => [
                    'next_city_number' => 22,
                    'city_average' => 31.42,
                    'city_average_updated_at' => '2026-12-17T06:00:12+00:00',
                    'has_pending_request' => false,
                    'next_grant' => $cityGrant,
                    'next_eligibility' => [
                        'passes' => true,
                        'failures' => [],
                        'requirements' => ['Has all of Urban Planning projects'],
                    ],
                    'grants' => [
                        $cityGrant,
                        [...$cityGrant, 'id' => 10, 'city_number' => 23, 'description' => 'Covers half the cost of city 23.', 'grant_percent' => 50, 'estimated_amount' => 33400000, 'is_next' => false],
                    ],
                    'requests' => [
                        [...$cityGrantRequest, 'id' => 64, 'city_number' => 21, 'grant_amount' => 56800000, 'status' => 'approved', 'requested_at' => '2026-11-02T17:20:31+00:00', 'approved_at' => '2026-11-02T21:04:55+00:00'],
                    ],
                ],
            ],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                'A city grant pays a percentage (`grant_percent`) of what the city costs in game. `estimated_amount` is that payout at today\'s prices; it is `null` when the cost cannot be worked out right now. The amount is fixed when you submit the request.',
                '`next_grant` is the tier for your next city (`next_city_number`), or `null` when the alliance offers none for that city. You can only request that tier.',
                '`city_average` is the average city count of the game\'s top 20 nations, which the game uses to price cities.',
                '`requests[].status` is `pending`, `approved` or `denied`.',
            ],
        ],
        'api.v1.city-grants.requests.store' => [
            'summary' => 'Request a city grant',
            'description' => 'Requests the grant for your next city. You do not choose the city: it is always your current city count plus one. Staff review the request and an approved grant is paid into the account you name.',
            'body' => $accountBody('An approved city grant is paid into it.'),
            'response' => ['data' => $cityGrantRequest],
            'errors' => [
                '422' => 'Refused. `code` says why: `city_grant_pending_request` (you already have one awaiting review), `city_grant_eligibility` (requirements not met), `city_grant_cooldown` (your in-game city or project timer is still running), `city_grant_policy_limit` (no grant for your next city, or you already received it), `city_grant_missing_audit` or `city_grant_insufficient_data` (your nation data is not current enough to verify). A missing or foreign `account_id` is a validation error.',
                '429' => 'Too many grant and city grant requests from your nation in the last minute.',
                '503' => '`city_grant_external_outage`: city cost data is unavailable, so nothing was submitted. Try again later.',
            ],
            'notes' => [
                'One pending city grant request at a time.',
                'Request it when you are ready to buy the city: `GET /city-grants` shows `next_eligibility` and `has_pending_request` so you can check first.',
            ],
        ],
    ],
];
