<?php

$resources = [
    'money' => 5000000.0,
    'coal' => 0.0,
    'oil' => 0.0,
    'uranium' => 0.0,
    'iron' => 0.0,
    'bauxite' => 0.0,
    'lead' => 0.0,
    'gasoline' => 2500.0,
    'munitions' => 2500.0,
    'steel' => 1000.0,
    'aluminum' => 800.0,
    'food' => 0.0,
];

$warAidRequest = [
    'id' => 318,
    'status' => 'pending',
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account_id' => 12,
    'account_name' => 'Primary',
    'note' => 'Three defensive wars, out of munitions',
    'resources' => $resources,
    'approved_at' => null,
    'denied_at' => null,
    'created_at' => '2026-12-17T09:12:44+00:00',
];

$approvedWarAid = [
    ...$warAidRequest,
    'status' => 'approved',
    'resources' => [...$resources, 'money' => 3000000.0],
    'approved_at' => '2026-12-17T13:58:02+00:00',
];

$rebuildingRequest = [
    'id' => 77,
    'cycle_id' => 3,
    'status' => 'pending',
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account_id' => 12,
    'account_name' => 'Primary',
    'tier_id' => 2,
    'tier_name' => 'C11-C20',
    'city_count' => 15,
    'target_infrastructure' => 1800.0,
    'estimated_amount' => 41250000.0,
    'approved_amount' => null,
    'note' => 'Rolled in the last round',
    'review_note' => null,
    'approved_at' => null,
    'denied_at' => null,
    'expired_at' => null,
    'created_at' => '2026-12-16T22:05:13+00:00',
];

$tier = [
    'id' => 2,
    'name' => 'C11-C20',
    'min_city_count' => 11,
    'max_city_count' => 20,
    'target_infrastructure' => 1800.0,
    'is_active' => true,
    'requirements' => ['urban_planning', 'center_for_civil_engineering'],
];

$tierBody = [
    'name' => ['type' => 'string', 'description' => 'Label for the tier, up to 255 characters.', 'example' => 'C11-C20'],
    'min_city_count' => ['type' => 'integer', 'required' => true, 'description' => 'Smallest city count the tier covers, 1 or more.', 'example' => 11],
    'max_city_count' => ['type' => 'integer', 'description' => 'Largest city count the tier covers. Leave out or send null for no upper limit.', 'example' => 20],
    'target_infrastructure' => ['type' => 'number', 'required' => true, 'description' => 'Infrastructure per city the alliance pays to rebuild to.', 'example' => 1800],
    'is_active' => ['type' => 'boolean', 'description' => 'Whether the tier is used. Left out, the tier is saved as inactive.', 'example' => true],
    'requirements' => [
        'type' => 'array',
        'description' => 'Projects the estimate assumes the nation has, which lower the infrastructure cost. Any of `urban_planning`, `advanced_urban_planning`, `center_for_civil_engineering`, `advanced_engineering_corps`, `government_support_agency`.',
        'example' => ['urban_planning', 'center_for_civil_engineering'],
    ],
];

$ineligibility = [
    'id' => 9,
    'cycle_id' => 3,
    'nation_id' => 222333,
    'nation' => ['id' => 222333, 'leader_name' => 'Cato', 'nation_name' => 'Utica'],
    'reason' => 'Left during the war',
    'created_at' => '2026-12-15T18:30:00+00:00',
];

$page = ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1];
$links = ['first' => '…?page=1', 'last' => '…?page=1', 'prev' => null, 'next' => null];

return [
    'key' => 'staff-war-aid-rebuilding',
    'title' => 'War aid and rebuilding',
    'audience' => 'staff',
    'order' => 81,
    'summary' => 'Review the war aid and rebuilding requests members send in, and manage the rebuilding tiers, estimates and exclusions. Approving a request credits the member\'s alliance bank account.',
    'endpoints' => [
        'api.v1.staff.war-aid.index' => [
            'summary' => 'List war aid requests',
            'description' => 'Every war aid request, newest first. Filter by status to get the queue waiting for a decision.',
            'query' => [
                'status' => ['type' => 'string', 'description' => 'Only requests in this state.', 'enum' => ['pending', 'approved', 'denied']],
                'page' => ['type' => 'integer', 'description' => 'Page to return.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Requests per page, up to 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$warAidRequest],
                'links' => $links,
                'meta' => [...$page, 'enabled' => true, 'pending_count' => 1],
            ],
            'errors' => ['422' => '`status` is not one of the listed values.'],
            'notes' => [
                '`resources` on a pending request is what the member asked for. On an approved request it is what was paid.',
                '`meta.enabled` says whether members can currently send new requests. Requests already waiting can be decided either way. The switch itself is only on the website.',
                '`nation` or `account_name` is `null` when the nation or account no longer exists.',
            ],
        ],
        'api.v1.staff.war-aid.approve' => [
            'summary' => 'Approve a war aid request',
            'description' => 'Approves a pending request and credits the amounts to the account the member chose. Send only the resources you want to change: anything you leave out is paid exactly as requested.',
            'path' => [
                'warAidRequest' => ['type' => 'integer', 'description' => 'War aid request ID.', 'example' => 318],
            ],
            'body' => [
                'money' => ['type' => 'integer', 'description' => 'Dollars to pay instead of the requested amount. Send 0 to pay none.', 'example' => 3000000],
                'coal' => ['type' => 'integer', 'description' => 'Coal to pay instead of the requested amount.'],
                'oil' => ['type' => 'integer', 'description' => 'Oil to pay instead of the requested amount.'],
                'uranium' => ['type' => 'integer', 'description' => 'Uranium to pay instead of the requested amount.'],
                'iron' => ['type' => 'integer', 'description' => 'Iron to pay instead of the requested amount.'],
                'bauxite' => ['type' => 'integer', 'description' => 'Bauxite to pay instead of the requested amount.'],
                'lead' => ['type' => 'integer', 'description' => 'Lead to pay instead of the requested amount.'],
                'gasoline' => ['type' => 'integer', 'description' => 'Gasoline to pay instead of the requested amount.'],
                'munitions' => ['type' => 'integer', 'description' => 'Munitions to pay instead of the requested amount.'],
                'steel' => ['type' => 'integer', 'description' => 'Steel to pay instead of the requested amount.'],
                'aluminum' => ['type' => 'integer', 'description' => 'Aluminum to pay instead of the requested amount.'],
                'food' => ['type' => 'integer', 'description' => 'Food to pay instead of the requested amount.'],
            ],
            'response' => ['data' => $approvedWarAid],
            'response_status' => 200,
            'errors' => [
                '400' => 'The `Idempotency-Key` header is missing.',
                '403' => 'The request is your own nation\'s. Another reviewer has to decide it unless your role may bypass self-restrictions.',
                '404' => 'There is no war aid request with that ID.',
                '422' => 'The request is no longer pending, an amount is negative or not a whole number, or the nation is no longer a member of the alliance.',
            ],
            'notes' => [
                'An empty body approves the request as the member sent it. The response shows what was actually paid.',
                'The approver chooses the amounts: they are whole numbers and are not capped at what the member asked for. That is why this endpoint is dangerous.',
                'The payout is a credit to the member\'s account inside the alliance bank, not an in-game bank transfer. The member is told by in-game message.',
                'Before paying, the site checks with the game that the nation is still in the alliance. If that check cannot be made the approval is refused and nothing is paid.',
                'A request can be decided once. A second approval with a new key gets a 422 and pays nothing; a retry with the same key returns the first answer.',
            ],
        ],
        'api.v1.staff.war-aid.deny' => [
            'summary' => 'Deny a war aid request',
            'description' => 'Closes a pending request without paying anything. The member is told by in-game message.',
            'path' => [
                'warAidRequest' => ['type' => 'integer', 'description' => 'War aid request ID.', 'example' => 318],
            ],
            'response' => ['data' => [...$warAidRequest, 'status' => 'denied', 'denied_at' => '2026-12-17T13:58:02+00:00']],
            'response_status' => 200,
            'errors' => [
                '403' => 'The request is your own nation\'s.',
                '404' => 'There is no war aid request with that ID.',
                '422' => 'The request is no longer pending.',
            ],
            'notes' => ['There is no field for a reason. The member can send a new request afterwards.'],
        ],
        'api.v1.staff.rebuilding.index' => [
            'summary' => 'Get the rebuilding cycle',
            'description' => 'The current rebuilding cycle as the staff page shows it: whether it is open, the totals, the tiers, the requests waiting for a decision, the excluded nations and one row for every member nation.',
            'response' => [
                'data' => [
                    'cycle' => ['id' => 3, 'enabled' => true, 'estimates_refreshed_at' => '2026-12-16T20:00:00+00:00'],
                    'stats' => [
                        'estimated_total' => 2350000000.0,
                        'estimated_nations' => 84,
                        'sent_total' => 612500000.0,
                        'estimated_but_unsent' => 1737500000.0,
                        'pending_requests' => 1,
                        'approved_requests' => 19,
                        'denied_requests' => 2,
                        'approval_rate_percent' => 90.48,
                        'average_approved_payout' => 32236842.11,
                        'applicant_nations' => 3,
                        'vacation_mode_nations' => 2,
                        'ineligible_nations' => 1,
                    ],
                    'tiers' => [$tier],
                    'pending_requests' => [$rebuildingRequest],
                    'ineligible' => [$ineligibility],
                    'nations' => [[
                        'nation_id' => 123456,
                        'leader_name' => 'Ada',
                        'city_count' => 15,
                        'estimated_amount' => 41250000.0,
                        'status' => 'pending',
                        'is_applicant' => false,
                        'is_vacation_mode' => false,
                        'is_ineligible' => false,
                    ]],
                ],
            ],
            'notes' => [
                'A cycle is one round of rebuilding, usually after a war. A nation can be paid once per cycle.',
                '`cycle.enabled` says whether members can send requests. Opening, closing and resetting a cycle are only on the website.',
                '`nations[].status` is the state of the nation\'s latest request this cycle, or `not_applied`. `estimated_amount` is 0 for nations without an estimate, such as applicants, nations in vacation mode and excluded nations.',
                'Estimates are only as fresh as `cycle.estimates_refreshed_at`. Use the refresh endpoint to recalculate them.',
                'Nothing here is paginated. Decided requests are listed by `GET /admin/rebuilding/requests`.',
            ],
        ],
        'api.v1.staff.rebuilding.requests.index' => [
            'summary' => 'List rebuilding requests',
            'description' => 'The rebuilding requests of the current cycle, newest first.',
            'query' => [
                'status' => ['type' => 'string', 'description' => 'Only requests in this state.', 'enum' => ['pending', 'approved', 'denied', 'expired']],
                'page' => ['type' => 'integer', 'description' => 'Page to return.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Requests per page, up to 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$rebuildingRequest],
                'links' => $links,
                'meta' => [...$page, 'cycle_id' => 3],
            ],
            'errors' => ['422' => '`status` is not one of the listed values.'],
            'notes' => [
                '`city_count` and `target_infrastructure` are what applied when the member sent the request. `estimated_amount` is the cost worked out at that moment, in dollars.',
                'Requests from earlier cycles are not listed. Pending requests become `expired` when staff reset the cycle.',
            ],
        ],
        'api.v1.staff.rebuilding.requests.approve' => [
            'summary' => 'Approve a rebuilding request',
            'description' => 'Approves a pending request and credits the money to the account the member chose.',
            'path' => [
                'rebuildingRequest' => ['type' => 'integer', 'description' => 'Rebuilding request ID.', 'example' => 77],
            ],
            'body' => [
                'approved_amount' => ['type' => 'number', 'description' => 'Dollars to pay. Left out, the request\'s `estimated_amount` is paid.', 'example' => 40000000],
                'review_note' => ['type' => 'string', 'description' => 'Note stored with the decision, up to 255 characters.', 'example' => 'Validated against war damage'],
            ],
            'response' => [
                'data' => [
                    ...$rebuildingRequest,
                    'status' => 'approved',
                    'approved_amount' => 40000000.0,
                    'review_note' => 'Validated against war damage',
                    'approved_at' => '2026-12-17T13:58:02+00:00',
                ],
            ],
            'response_status' => 200,
            'errors' => [
                '400' => 'The `Idempotency-Key` header is missing.',
                '403' => 'The request is your own nation\'s. Another reviewer has to decide it unless your role may bypass self-restrictions.',
                '404' => 'There is no rebuilding request with that ID.',
                '422' => 'The request is no longer pending, the amount is negative, or the nation is no longer eligible: it left the alliance, became an applicant, entered vacation mode, was marked ineligible, has no matching tier, or was already paid this cycle.',
            ],
            'notes' => [
                'The approver chooses the amount: it is rounded to whole dollars and is not capped at the request\'s estimate. That is why this endpoint is dangerous.',
                'The payout is a credit to the member\'s account inside the alliance bank, not an in-game bank transfer. The member is told by in-game message.',
                'A request can be decided once. A second approval with a new key gets a 422 and pays nothing; a retry with the same key returns the first answer.',
            ],
        ],
        'api.v1.staff.rebuilding.requests.deny' => [
            'summary' => 'Deny a rebuilding request',
            'description' => 'Closes a pending request without paying anything. The member is told by in-game message.',
            'path' => [
                'rebuildingRequest' => ['type' => 'integer', 'description' => 'Rebuilding request ID.', 'example' => 77],
            ],
            'body' => [
                'review_note' => ['type' => 'string', 'description' => 'Note stored with the decision, up to 255 characters.', 'example' => 'Infrastructure was sold, not lost'],
            ],
            'response' => [
                'data' => [
                    ...$rebuildingRequest,
                    'status' => 'denied',
                    'review_note' => 'Infrastructure was sold, not lost',
                    'denied_at' => '2026-12-17T13:58:02+00:00',
                ],
            ],
            'response_status' => 200,
            'errors' => [
                '403' => 'The request is your own nation\'s.',
                '404' => 'There is no rebuilding request with that ID.',
                '422' => 'The request is no longer pending.',
            ],
            'notes' => ['A denied nation can send a new request in the same cycle.'],
        ],
        'api.v1.staff.rebuilding.tiers.store' => [
            'summary' => 'Create a rebuilding tier',
            'description' => 'A tier sets the infrastructure level nations in a city range are rebuilt to.',
            'body' => $tierBody,
            'response' => ['data' => $tier],
            'errors' => ['422' => 'A required field is missing, `max_city_count` is below `min_city_count`, a requirement is not one of the listed values, or the city range overlaps another active tier.'],
            'notes' => [
                'Send `is_active: true` for a tier that should be used. The overlap check also runs when `is_active` is left out, even though the tier is then saved inactive.',
                'New tiers change estimates only after the next estimate refresh.',
            ],
        ],
        'api.v1.staff.rebuilding.tiers.update' => [
            'summary' => 'Change a rebuilding tier',
            'description' => 'Replaces every field of the tier, so send the full tier each time.',
            'path' => [
                'tier' => ['type' => 'integer', 'description' => 'Rebuilding tier ID.', 'example' => 2],
            ],
            'body' => $tierBody,
            'response' => ['data' => $tier],
            'errors' => [
                '404' => 'There is no tier with that ID.',
                '422' => 'A required field is missing, `max_city_count` is below `min_city_count`, a requirement is not one of the listed values, or the city range overlaps another active tier.',
            ],
            'notes' => ['Fields you leave out are reset: `is_active` to false, `requirements` to none, `max_city_count` to no upper limit and `name` to empty.'],
        ],
        'api.v1.staff.rebuilding.tiers.destroy' => [
            'summary' => 'Delete a rebuilding tier',
            'path' => [
                'tier' => ['type' => 'integer', 'description' => 'Rebuilding tier ID.', 'example' => 2],
            ],
            'response' => ['data' => ['id' => 2, 'deleted' => true]],
            'errors' => ['404' => 'There is no tier with that ID.'],
            'notes' => ['Requests that used the tier keep their own copy of its city count and target infrastructure; only their `tier_name` becomes `null`.'],
        ],
        'api.v1.staff.rebuilding.ineligible.store' => [
            'summary' => 'Exclude a nation from this cycle',
            'description' => 'Marks a nation as ineligible for the current rebuilding cycle. It can no longer send a request, a request it already sent can no longer be approved, and its estimate is removed.',
            'body' => [
                'nation_id' => ['type' => 'integer', 'required' => true, 'description' => 'In-game ID of the nation. It must be a nation the site has synced.', 'example' => 222333],
                'reason' => ['type' => 'string', 'description' => 'Why, up to 255 characters.', 'example' => 'Left during the war'],
            ],
            'response' => ['data' => $ineligibility],
            'errors' => ['422' => 'The nation is unknown or the reason is too long.'],
            'notes' => ['Excluding a nation that is already excluded updates the reason and answers 200 instead of 201.'],
        ],
        'api.v1.staff.rebuilding.ineligible.destroy' => [
            'summary' => 'Restore a nation\'s eligibility',
            'description' => 'Removes the exclusion and recalculates the nation\'s estimate if it qualifies.',
            'path' => [
                'ineligibility' => ['type' => 'integer', 'description' => 'The `id` of the exclusion, not the nation ID.', 'example' => 9],
            ],
            'response' => ['data' => ['id' => 9, 'deleted' => true]],
            'errors' => ['404' => 'There is no exclusion with that ID.'],
        ],
        'api.v1.staff.rebuilding.refresh-estimates' => [
            'summary' => 'Recalculate rebuilding estimates',
            'description' => 'Throws away the stored estimates of a cycle and works them out again from every member nation\'s current cities and the active tiers.',
            'body' => [
                'cycle_id' => ['type' => 'integer', 'description' => 'Cycle to recalculate. Left out, the current cycle.', 'example' => 3],
            ],
            'response' => ['data' => ['cycle_id' => 3, 'estimates' => 84]],
            'response_status' => 200,
            'errors' => ['422' => '`cycle_id` is not a whole number of 1 or more.'],
            'notes' => [
                '`estimates` is the number of nations that now have an estimate. Applicants, nations in vacation mode, excluded nations, nations without a matching tier and nations already paid this cycle get none.',
                'This runs while you wait and reads every member nation, so expect it to take a few seconds in a large alliance.',
                'Requests already sent keep the estimate they were sent with.',
            ],
        ],
    ],
];
