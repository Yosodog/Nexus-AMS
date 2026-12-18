<?php

$requirementTree = [
    'group' => 'all',
    'rules' => [
        ['field' => 'num_cities', 'operator' => 'gte', 'value' => 10, 'message' => ''],
    ],
];

$grant = [
    'id' => 4,
    'name' => 'Infrastructure Grant',
    'slug' => 'infrastructure-grant',
    'description' => 'Helps members rebuild infrastructure after a war.',
    'is_enabled' => true,
    'is_one_time' => false,
    'version' => 3,
    'payout' => [
        'money' => 5000000,
        'coal' => 0,
        'oil' => 0,
        'uranium' => 0,
        'iron' => 0,
        'bauxite' => 0,
        'lead' => 0,
        'gasoline' => 0,
        'munitions' => 0,
        'steel' => 2500,
        'aluminum' => 0,
        'food' => 0,
    ],
    'validation_rules' => $requirementTree,
    'requirement_summary' => ['City count >= 10'],
    'created_at' => '2026-03-02T17:40:11+00:00',
    'updated_at' => '2026-11-20T09:12:45+00:00',
];

$application = [
    'id' => 918,
    'status' => 'approved',
    'grant_id' => 4,
    'program_name' => 'Infrastructure Grant',
    'program_version' => 3,
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account' => ['id' => 77, 'name' => 'Main'],
    'payout_source' => 'application',
    'payout' => $grant['payout'],
    'decision' => [
        'reason_code' => 'approved',
        'reason_label' => 'Approved',
        'explanation' => null,
        'internal_note' => 'Checked war history by hand.',
        'reviewer' => ['id' => 9, 'name' => 'Grace'],
    ],
    'submitted_at' => '2026-12-16T21:03:10+00:00',
    'decided_at' => '2026-12-17T08:15:42+00:00',
    'approved_at' => '2026-12-17T08:15:42+00:00',
    'denied_at' => null,
    'disbursed_at' => '2026-12-17T08:15:42+00:00',
    'created_at' => '2026-12-16T21:03:10+00:00',
];

$cityGrant = [
    'id' => 12,
    'city_number' => 15,
    'grant_percent' => 100,
    'estimated_amount' => 48250000,
    'enabled' => true,
    'description' => 'Full cost of city 15.',
    'requirements' => $requirementTree,
    'requirement_summary' => ['City count >= 10'],
    'pending_requests' => 2,
    'created_at' => '2026-02-11T10:00:00+00:00',
    'updated_at' => '2026-10-01T10:00:00+00:00',
];

$cityGrantRequest = [
    'id' => 301,
    'status' => 'approved',
    'city_number' => 15,
    'grant_amount' => 48250000,
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account_id' => 77,
    'approved_at' => '2026-12-17T08:20:00+00:00',
    'denied_at' => null,
    'created_at' => '2026-12-16T19:44:02+00:00',
];

$pagination = [
    'links' => ['first' => '...?page=1', 'last' => '...?page=1', 'prev' => null, 'next' => null],
];

$grantBody = [
    'name' => ['type' => 'string', 'required' => true, 'description' => 'Grant name, unique among grants. The slug members use is derived from it.', 'example' => 'Infrastructure Grant'],
    'description' => ['type' => 'string', 'required' => true, 'description' => 'What the grant is for. Shown to members.', 'example' => 'Helps members rebuild infrastructure after a war.'],
    'money' => ['type' => 'integer', 'description' => 'Money paid out, a whole number of 0 or more. Left out means 0.', 'example' => 5000000],
    'coal' => ['type' => 'integer', 'description' => 'Amount of the resource paid out, a whole number of 0 or more. The same field exists for `oil`, `uranium`, `iron`, `bauxite`, `lead`, `gasoline`, `munitions`, `steel`, `aluminum` and `food`. Any resource left out is set to 0.', 'example' => 0],
    'steel' => ['type' => 'integer', 'description' => 'See `coal`.', 'example' => 2500],
    'is_enabled' => ['type' => 'boolean', 'description' => 'Whether members can apply. Left out means false.', 'example' => true],
    'is_one_time' => ['type' => 'boolean', 'description' => 'Whether a nation can only ever receive this grant once. Left out means false.', 'example' => false],
    'validation_rules' => ['type' => 'object', 'description' => 'Eligibility requirements as a tree of groups (`group`: `all`, `any` or `not`, with `rules`) and conditions (`field`, `operator`, `value`, optional `message`). Leave it out or send null for no requirements. Read an existing grant to see the format.', 'example' => $requirementTree],
];

$decisionBody = [
    'decision_explanation' => ['type' => 'string', 'description' => 'Explanation the member will see, up to 1,000 characters. Keep security, fraud and internal risk details out of it.', 'example' => 'Reach ten cities and apply again.'],
    'decision_internal_note' => ['type' => 'string', 'description' => 'Staff-only note, up to 2,000 characters.', 'example' => 'Applied two days after joining.'],
];

$cityGrantBody = [
    'city_number' => ['type' => 'integer', 'required' => true, 'description' => 'The city this grant pays for (1 or higher). Only one grant may exist per city number.', 'example' => 15],
    'grant_amount' => ['type' => 'integer', 'required' => true, 'description' => 'Share of the city cost that is paid, as a percentage from 1 to 1000.', 'example' => 100],
    'enabled' => ['type' => 'boolean', 'required' => true, 'description' => 'Whether members can request this grant.', 'example' => true],
    'description' => ['type' => 'string', 'description' => 'Short note shown with the grant, up to 255 characters.', 'example' => 'Full cost of city 15.'],
    'requirements' => ['type' => 'object', 'description' => 'Eligibility requirements, in the same tree format as grant `validation_rules`. Leave it out or send null for no requirements.', 'example' => $requirementTree],
];

return [
    'key' => 'staff-grants',
    'title' => 'Grants and city grants',
    'audience' => 'staff',
    'order' => 75,
    'summary' => 'Manage grant programs and city grant tiers, and review the requests members send in. Approving a request pays the member\'s account straight away, so the two approve endpoints are dangerous endpoints; denying is not.',
    'endpoints' => [
        'api.v1.staff.grants.index' => [
            'summary' => 'List grants',
            'description' => 'Every grant program, newest first, including disabled ones.',
            'query' => [
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => ['data' => [$grant], ...$pagination, 'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1]],
            'notes' => [
                '`payout` is what one approved application pays. All amounts are whole numbers.',
                '`version` goes up every time the grant is edited. An application remembers the version and payout it was submitted under.',
                '`requirement_summary` is the same plain-language list the admin page shows.',
            ],
        ],
        'api.v1.staff.grants.show' => [
            'summary' => 'Get one grant',
            'path' => ['grant' => ['type' => 'integer', 'description' => 'Grant ID.', 'example' => 4]],
            'response' => ['data' => $grant],
            'errors' => ['404' => 'No grant has this ID.'],
        ],
        'api.v1.staff.grants.store' => [
            'summary' => 'Create a grant',
            'description' => 'Creates a grant program. It starts at version 1.',
            'body' => $grantBody,
            'response' => ['data' => [...$grant, 'version' => 1]],
            'errors' => ['422' => 'A field is invalid: the name is missing or already used, an amount is negative or not whole, or the requirements tree is malformed. `errors` names each field.'],
            'notes' => ['The admin form\'s `validation_rules_json` field (the tree as a JSON string) is accepted too. If you send it, it wins over `validation_rules`.'],
        ],
        'api.v1.staff.grants.update' => [
            'summary' => 'Replace a grant',
            'description' => 'Replaces every setting of the grant with what you send. Pending applications keep the payout they were submitted with.',
            'path' => ['grant' => ['type' => 'integer', 'description' => 'Grant ID.', 'example' => 4]],
            'body' => $grantBody,
            'response' => ['data' => $grant],
            'errors' => [
                '404' => 'No grant has this ID.',
                '422' => 'A field is invalid. `errors` names each field.',
            ],
            'notes' => [
                'This is a full replacement, not a patch: a resource you leave out becomes 0, `is_enabled` and `is_one_time` become false when left out, and leaving out `validation_rules` removes the requirements. Read the grant first and send back everything you want to keep.',
                'The version goes up by one when anything changed.',
            ],
        ],
        'api.v1.staff.grants.toggle' => [
            'summary' => 'Enable or disable a grant',
            'description' => 'Flips `is_enabled` and changes nothing else. Members cannot apply for a disabled grant, and its pending applications cannot be approved until it is enabled again.',
            'path' => ['grant' => ['type' => 'integer', 'description' => 'Grant ID.', 'example' => 4]],
            'response' => ['data' => [...$grant, 'is_enabled' => false, 'version' => 4]],
            'response_status' => 200,
            'errors' => ['404' => 'No grant has this ID.'],
            'notes' => ['Counts as an edit: the version goes up by one. Call it again to flip back.'],
        ],
        'api.v1.staff.grant-applications.index' => [
            'summary' => 'List grant applications',
            'description' => 'Grant applications, newest first. Use `status=pending` for the review queue, or leave the filter out for the full history.',
            'query' => [
                'status' => ['type' => 'string', 'description' => 'Only applications in this state.', 'enum' => ['pending', 'approved', 'denied']],
                'grant_id' => ['type' => 'integer', 'description' => 'Only applications for this grant.'],
                'nation_id' => ['type' => 'integer', 'description' => 'Only applications from this nation.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => ['data' => [$application], ...$pagination, 'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'approvals_enabled' => true, 'pending_count' => 3]],
            'errors' => ['422' => 'A filter is invalid, for example an unknown status.'],
            'notes' => [
                '`decision.internal_note` is only present when you also hold the `manage-grants` permission.',
                '`payout` is what approving pays. `payout_source` is `application` when the amounts were recorded at submission, or `current_grant` for older applications that are paid from the grant as it is now.',
                '`meta.approvals_enabled` is false while an administrator has paused grant approvals. Approving then fails for every application.',
                '`program_name` and `program_version` are null for applications submitted before grant history was recorded.',
            ],
        ],
        'api.v1.staff.grant-applications.approve' => [
            'summary' => 'Approve a grant application',
            'description' => 'Approves a pending application and deposits the payout into the account the member chose. The member is notified.',
            'path' => ['application' => ['type' => 'integer', 'description' => 'Grant application ID.', 'example' => 918]],
            'body' => $decisionBody,
            'response' => ['data' => $application],
            'response_status' => 200,
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '403' => 'Dangerous endpoints are turned off for this site (`code` is `dangerous_endpoints_disabled`), the token lacks the payouts scope (`scope_missing`), or it is your own nation\'s application: another reviewer must decide it unless you hold `bypass-self-restrictions`.',
                '404' => 'No application has this ID.',
                '409' => 'The application could not be approved and is now in another state (`status` says which). This happens when the chosen account no longer belongs to the applicant: the application is denied instead and nothing is paid.',
                '422' => 'The application is not pending (`code` is `not_pending`), grant approvals are paused, the grant is disabled, or the nation is no longer an eligible alliance member. `message` says which.',
            ],
            'notes' => [
                'The money moves immediately and cannot be undone through the API.',
                'Membership is checked live against Politics & War before paying.',
                'A second approval of the same application is refused and pays nothing. Reuse the same Idempotency-Key when you retry after a timeout so you get the first answer back.',
            ],
        ],
        'api.v1.staff.grant-applications.deny' => [
            'summary' => 'Deny a grant application',
            'description' => 'Denies a pending application. Nothing is paid and the member is notified with the reason.',
            'path' => ['application' => ['type' => 'integer', 'description' => 'Grant application ID.', 'example' => 918]],
            'body' => [
                'reason_code' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'The reason the member is shown.',
                    'enum' => ['eligibility_not_met', 'more_information_required', 'already_received', 'program_unavailable', 'account_unavailable', 'policy_requirements_not_met', 'other_policy_reason'],
                    'example' => 'eligibility_not_met',
                ],
                'decision_explanation' => [...$decisionBody['decision_explanation'], 'description' => $decisionBody['decision_explanation']['description'].' Required when the reason is `other_policy_reason`.'],
                'decision_internal_note' => $decisionBody['decision_internal_note'],
            ],
            'response' => ['data' => [
                ...$application,
                'status' => 'denied',
                'decision' => [
                    'reason_code' => 'eligibility_not_met',
                    'reason_label' => 'Eligibility requirements not met',
                    'explanation' => 'Reach ten cities and apply again.',
                    'internal_note' => 'Applied two days after joining.',
                    'reviewer' => ['id' => 9, 'name' => 'Grace'],
                ],
                'approved_at' => null,
                'denied_at' => '2026-12-17T08:15:42+00:00',
                'disbursed_at' => null,
            ]],
            'response_status' => 200,
            'errors' => [
                '403' => 'It is your own nation\'s application. Another reviewer must decide it unless you hold `bypass-self-restrictions`.',
                '404' => 'No application has this ID.',
                '422' => 'The application is not pending (`code` is `not_pending`), the reason is missing or unknown, or the explanation is missing for `other_policy_reason`.',
            ],
        ],
        'api.v1.staff.city-grants.index' => [
            'summary' => 'List city grants',
            'description' => 'Every city grant tier, ordered by city number.',
            'query' => [
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => ['data' => [$cityGrant], ...$pagination, 'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1]],
            'notes' => [
                '`grant_percent` is the share of the city\'s purchase cost that is paid, not a money amount.',
                '`estimated_amount` is what a request made now would pay, from the current city cost. It is null when the cost cannot be worked out right now.',
                '`pending_requests` counts requests for this city number that are waiting for review.',
            ],
        ],
        'api.v1.staff.city-grants.store' => [
            'summary' => 'Create a city grant',
            'body' => $cityGrantBody,
            'response' => ['data' => [...$cityGrant, 'pending_requests' => 0]],
            'errors' => ['422' => 'A field is invalid: a grant already exists for that city number, the percentage is outside 1 to 1000, or the requirements tree is malformed.'],
            'notes' => ['The admin form\'s `requirements_json` field (the tree as a JSON string) is accepted too. If you send it, it wins over `requirements`.'],
        ],
        'api.v1.staff.city-grants.update' => [
            'summary' => 'Replace a city grant',
            'description' => 'Replaces every setting of the city grant with what you send.',
            'path' => ['city_grant' => ['type' => 'integer', 'description' => 'City grant ID.', 'example' => 12]],
            'body' => $cityGrantBody,
            'response' => ['data' => $cityGrant],
            'errors' => [
                '404' => 'No city grant has this ID.',
                '422' => 'A field is invalid. `errors` names each field.',
            ],
            'notes' => [
                'This is a full replacement: leaving out `requirements` removes them and leaving out `description` clears it.',
                'Requests already waiting keep the amount worked out when they were made, but approval re-checks the tier\'s current requirements and whether it is enabled.',
            ],
        ],
        'api.v1.staff.city-grant-requests.index' => [
            'summary' => 'List city grant requests',
            'description' => 'City grant requests, newest first. Use `status=pending` for the review queue.',
            'query' => [
                'status' => ['type' => 'string', 'description' => 'Only requests in this state.', 'enum' => ['pending', 'approved', 'denied']],
                'city_number' => ['type' => 'integer', 'description' => 'Only requests for this city number.'],
                'nation_id' => ['type' => 'integer', 'description' => 'Only requests from this nation.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => ['data' => [$cityGrantRequest], ...$pagination, 'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'approvals_enabled' => true, 'pending_count' => 2]],
            'errors' => ['422' => 'A filter is invalid, for example an unknown status.'],
            'notes' => [
                '`grant_amount` is the money that approving pays. It was fixed when the member made the request.',
                '`meta.approvals_enabled` is false while an administrator has paused grant approvals.',
            ],
        ],
        'api.v1.staff.city-grant-requests.approve' => [
            'summary' => 'Approve a city grant request',
            'description' => 'Approves a pending request and deposits `grant_amount` into the account the member chose. The member is notified.',
            'path' => ['CityGrantRequest' => ['type' => 'integer', 'description' => 'City grant request ID.', 'example' => 301]],
            'response' => ['data' => $cityGrantRequest],
            'response_status' => 200,
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '403' => 'Dangerous endpoints are turned off for this site (`code` is `dangerous_endpoints_disabled`), the token lacks the payouts scope (`scope_missing`), or it is your own nation\'s request: another reviewer must decide it unless you hold `bypass-self-restrictions`.',
                '404' => 'No request has this ID.',
                '409' => 'The request could not be approved and is now in another state (`status` says which). This happens when the chosen account no longer belongs to the nation: the request is denied instead and nothing is paid.',
                '422' => 'The request is not pending (`code` is `not_pending`), grant approvals are paused, the tier is disabled or deleted, or the nation no longer meets the tier\'s requirements or is no longer an eligible alliance member. `message` says which.',
            ],
            'notes' => [
                'The money moves immediately and cannot be undone through the API.',
                'Eligibility is checked again at approval, and membership is checked live against Politics & War.',
                'A second approval of the same request is refused and pays nothing. Reuse the same Idempotency-Key when you retry after a timeout.',
            ],
        ],
        'api.v1.staff.city-grant-requests.deny' => [
            'summary' => 'Deny a city grant request',
            'description' => 'Denies a pending request. Nothing is paid and the member is notified.',
            'path' => ['CityGrantRequest' => ['type' => 'integer', 'description' => 'City grant request ID.', 'example' => 301]],
            'response' => ['data' => [...$cityGrantRequest, 'status' => 'denied', 'approved_at' => null, 'denied_at' => '2026-12-17T08:20:00+00:00']],
            'response_status' => 200,
            'errors' => [
                '403' => 'It is your own nation\'s request. Another reviewer must decide it unless you hold `bypass-self-restrictions`.',
                '404' => 'No request has this ID.',
                '422' => 'The request is not pending (`code` is `not_pending`).',
            ],
        ],
    ],
];
