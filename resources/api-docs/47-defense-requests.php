<?php

$resources = [
    'money' => 125000.0,
    'coal' => 0.0,
    'oil' => 0.0,
    'uranium' => 0.0,
    'iron' => 0.0,
    'bauxite' => 0.0,
    'lead' => 0.0,
    'gasoline' => 500.0,
    'munitions' => 500.0,
    'steel' => 0.0,
    'aluminum' => 0.0,
    'food' => 450.0,
];

$nation = ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada', 'alliance_id' => 877];
$enemy = ['id' => 654321, 'nation_name' => 'Hopperland', 'leader_name' => 'Grace', 'alliance_id' => 4321];
$helper = ['id' => 222333, 'nation_name' => 'Turingia', 'leader_name' => 'Alan', 'alliance_id' => 877];

$war = [
    'id' => 2456789,
    'date' => '2026-12-16T14:02:11+00:00',
    'war_type' => 'ORDINARY',
    'reason' => 'Counter',
    'turns_left' => 48,
    'att_id' => 654321,
    'def_id' => 123456,
    'naval_blockade' => 654321,
    'attacker' => $enemy,
    'defender' => $nation,
];

$warAidRequest = [
    'id' => 31,
    'status' => 'pending',
    'account_id' => 12,
    'note' => 'Lost my navy to a three-nation blitz',
    'resources' => $resources,
    'approved_at' => null,
    'denied_at' => null,
    'created_at' => '2026-12-17T13:40:00+00:00',
];

$rebuildingRequest = [
    'id' => 8,
    'cycle_id' => 3,
    'status' => 'pending',
    'account_id' => 12,
    'city_count' => 21,
    'target_infrastructure' => 1700.0,
    'estimated_amount' => 48250000.0,
    'approved_amount' => null,
    'note' => 'Rebuilding after the December war',
    'approved_at' => null,
    'denied_at' => null,
    'expired_at' => null,
    'created_at' => '2026-12-17T13:45:00+00:00',
];

$intelReport = [
    'id' => 77,
    'nation_id' => 654321,
    'nation_name' => 'Hopperland',
    'resources' => [...$resources, 'money' => 1000.0, 'coal' => 2.0, 'oil' => 3.0, 'uranium' => 4.0, 'iron' => 6.0, 'bauxite' => 7.0, 'lead' => 5.0, 'gasoline' => 8.0, 'munitions' => 9.0, 'steel' => 10.0, 'aluminum' => 11.0, 'food' => 12.0],
    'operation_cost' => 50.0,
    'spies_captured' => 2,
    'was_detected' => true,
    'source' => 'api',
    'submitted_by' => 'Ada',
    'raw_text' => 'Your spies gathered intelligence about Hopperland. Hopperland has $1,000.00, 2 coal, …',
    'created_at' => '2026-12-17T13:50:00+00:00',
    'updated_at' => '2026-12-17T13:50:00+00:00',
];

$reliefRequest = [
    'id' => 5,
    'war_id' => 2456789,
    'status' => 'pending',
    'is_active' => true,
    'note' => 'Need a naval break before the next turn change',
    'deadline_at' => '2026-12-17T19:55:00+00:00',
    'requester' => $nation,
    'blockading_nation_id' => 654321,
    'blockading_nation' => $enemy,
    'claimed_by' => null,
    'claimed_at' => null,
    'resolved_at' => null,
    'cancelled_at' => null,
    'expired_at' => null,
    'resolution_reason' => null,
    'created_at' => '2026-12-17T13:55:00+00:00',
];

$pagination = [
    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
];

$links = ['first' => '…?page=1', 'last' => '…?page=1', 'prev' => null, 'next' => null];

$reliefMembership = 'You cannot use blockade relief: your account needs a linked Discord account and a nation that is a member (not an applicant) of the alliance. The reason is in `errors.membership`.';

return [
    'key' => 'defense-requests',
    'title' => 'War aid, rebuilding, intel and blockade relief',
    'audience' => 'member',
    'order' => 47,
    'summary' => 'Ask the alliance for war aid or a rebuilding payout, share spy reports, and coordinate breaking naval blockades.',
    'endpoints' => [
        'api.v1.defense.war-aid.index' => [
            'summary' => 'List your war aid requests',
            'description' => 'Your war aid requests, newest first. `meta` says whether war aid is open, whether you already have a request waiting, and lists your active wars.',
            'query' => $pagination,
            'response' => [
                'data' => [$warAidRequest],
                'links' => $links,
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 25,
                    'total' => 1,
                    'enabled' => true,
                    'has_pending_request' => true,
                    'active_wars' => [$war],
                ],
            ],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`status` is `pending`, `approved` or `denied`.',
                'After approval, `resources` holds the amounts staff actually sent, which can differ from what you asked for.',
                'In `active_wars`, `naval_blockade` is the ID of the nation holding the blockade, or `null`.',
            ],
        ],
        'api.v1.defense.war-aid.store' => [
            'summary' => 'Request war aid',
            'description' => 'Asks staff to send money and resources to one of your accounts. Nothing is paid until staff approve the request. You can have one request waiting at a time.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your own accounts. Approved aid is credited there.', 'example' => 12],
                'note' => ['type' => 'string', 'required' => true, 'description' => 'Why you need the aid, up to 255 characters.', 'example' => 'Lost my navy to a three-nation blitz'],
                'money' => ['type' => 'integer', 'description' => 'Money wanted, a whole number of 0 or more.', 'example' => 125000],
                'coal' => ['type' => 'integer', 'description' => 'Coal wanted.'],
                'oil' => ['type' => 'integer', 'description' => 'Oil wanted.'],
                'uranium' => ['type' => 'integer', 'description' => 'Uranium wanted.'],
                'iron' => ['type' => 'integer', 'description' => 'Iron wanted.'],
                'bauxite' => ['type' => 'integer', 'description' => 'Bauxite wanted.'],
                'lead' => ['type' => 'integer', 'description' => 'Lead wanted.'],
                'gasoline' => ['type' => 'integer', 'description' => 'Gasoline wanted.', 'example' => 500],
                'munitions' => ['type' => 'integer', 'description' => 'Munitions wanted.', 'example' => 500],
                'steel' => ['type' => 'integer', 'description' => 'Steel wanted.'],
                'aluminum' => ['type' => 'integer', 'description' => 'Aluminum wanted.'],
                'food' => ['type' => 'integer', 'description' => 'Food wanted.', 'example' => 450],
            ],
            'response' => ['data' => $warAidRequest],
            'errors' => [
                '403' => 'Your account is not linked to a synced nation.',
                '422' => 'War aid is switched off (`code: war_aid_disabled`); a field is invalid; the account is not yours (`errors.account_id`); your nation is not a member of the alliance or is an applicant (`errors.alliance`); or you already have a pending request (`errors.pending`).',
            ],
            'notes' => [
                'Amounts are whole numbers. Leave a resource out to ask for none of it.',
                'Check `meta.enabled` and `meta.has_pending_request` on the list endpoint before sending.',
            ],
        ],
        'api.v1.defense.rebuilding.index' => [
            'summary' => 'List your rebuilding requests',
            'description' => 'Your rebuilding requests, newest first. `meta` says whether rebuilding is open, which cycle is running, and what your nation would receive right now.',
            'query' => $pagination,
            'response' => [
                'data' => [$rebuildingRequest],
                'links' => $links,
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 25,
                    'total' => 1,
                    'enabled' => true,
                    'cycle_id' => 3,
                    'estimate' => [
                        'eligible' => true,
                        'reason' => null,
                        'city_count' => 21,
                        'amount' => 48250000.0,
                        'tier' => ['id' => 2, 'name' => 'C16-C25', 'target_infrastructure' => 1700.0],
                    ],
                ],
            ],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`status` is `pending`, `approved`, `denied` or `expired`. A request expires when staff start a new cycle before reviewing it.',
                '`estimate.amount` is the cost of bringing every city up to the tier\'s `target_infrastructure`. It is 0 when you are not eligible, and `estimate.reason` says why.',
                '`approved_amount` is what staff paid, which can differ from `estimated_amount`.',
                '`estimate.tier` is `null` when no tier covers your city count.',
            ],
        ],
        'api.v1.defense.rebuilding.store' => [
            'summary' => 'Request a rebuilding payout',
            'description' => 'Asks staff for this cycle\'s rebuilding payout into one of your accounts. The amount is worked out by the site from your cities; you do not send one. One request per cycle.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your own accounts. The payout is credited there when approved.', 'example' => 12],
                'note' => ['type' => 'string', 'description' => 'Anything staff should know, up to 255 characters.', 'example' => 'Rebuilding after the December war'],
            ],
            'response' => ['data' => $rebuildingRequest],
            'errors' => [
                '403' => 'Your account is not linked to a synced nation.',
                '404' => 'The account is not one of yours.',
                '422' => '`account_id` is missing or unknown, or the request was refused. `errors.rebuilding` says why: rebuilding is closed, you are not eligible (outside the alliance, applicant, vacation mode, no tier for your city count, marked ineligible, or already paid this cycle), or you already have a pending request.',
            ],
            'notes' => ['`meta.estimate` on the list endpoint shows in advance whether a request would be accepted and for how much.'],
        ],
        'api.v1.defense.intel.index' => [
            'summary' => 'List shared intel reports',
            'description' => 'Spy reports members have shared with the alliance, newest first: what the target nation held when it was spied on.',
            'query' => [
                'nation_id' => ['type' => 'integer', 'description' => 'Only reports about this nation.', 'example' => 654321],
                ...$pagination,
            ],
            'response' => [
                'data' => [$intelReport],
                'links' => $links,
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'nation' => $enemy],
            ],
            'errors' => [
                '404' => '`nation_id` is not a nation known to this site.',
                '422' => '`nation_id` is not a positive number.',
            ],
            'notes' => [
                '`nation_id` is `null` on a report whose nation name did not match a synced nation when it was filed.',
                'The nation filter matches by nation ID or by the nation\'s current name.',
                '`submitted_by` is the member\'s display name, or `null` for reports that came from the Discord bot.',
                '`meta.nation` is the nation you filtered by, or `null`.',
            ],
        ],
        'api.v1.defense.intel.store' => [
            'summary' => 'Share an intel report',
            'description' => 'Send the text of a "gather intelligence" spy result exactly as Politics & War shows it. The site reads the nation name, money and resources out of it and adds it to the shared library.',
            'body' => [
                'report' => ['type' => 'string', 'required' => true, 'description' => 'The full spy result text, 10 to 5000 characters.', 'example' => 'Your spies gathered intelligence about Hopperland. Hopperland has $1,000.00, 2 coal, 3 oil, 4 uranium, 5 lead, 6 iron, 7 bauxite, 8 gasoline, 9 munitions, 10 steel, 11 aluminum and 12 food. The operation cost you $50. 2 of your spies were captured.'],
                'source' => ['type' => 'string', 'description' => 'A short label for where the report came from, up to 50 characters.', 'default' => 'api'],
            ],
            'response' => ['data' => $intelReport],
            'errors' => [
                '422' => 'The text is too short or too long, or it could not be read as a spy report (`code: intel_report_unreadable`).',
            ],
            'notes' => [
                'Sending the same report again does not create a duplicate: you get the existing report back with status 200 instead of 201.',
                'Keep the original wording intact; the parser relies on it.',
            ],
        ],
        'api.v1.defense.blockade-relief.index' => [
            'summary' => 'Get your blockade relief overview',
            'description' => 'Three lists in one call: your active wars in which the opponent blockades you, the relief requests you opened, and the open requests from other members that your nation could take.',
            'response' => [
                'data' => [
                    'blockaded_wars' => [$war],
                    'requests' => [$reliefRequest],
                    'available_requests' => [[
                        ...$reliefRequest,
                        'id' => 6,
                        'war_id' => 2456801,
                        'requester' => $helper,
                        'note' => null,
                    ]],
                ],
            ],
            'errors' => ['422' => $reliefMembership],
            'notes' => [
                '`status` is `pending`, `claimed`, `resolved`, `cancelled` or `expired`. `is_active` is true for `pending` and `claimed`.',
                '`requests` holds your newest 50. `available_requests` holds open requests before their deadline that your nation qualifies for: active recently, has ships, not in vacation mode, and either already at war with the blockader or in range with a free offensive slot.',
                'A request ends on its own when the deadline passes (`expired`), or when the war or the blockade ends (`resolved`); `resolution_reason` says which.',
                'This endpoint is not paginated.',
            ],
        ],
        'api.v1.defense.blockade-relief.store' => [
            'summary' => 'Ask for blockade relief',
            'description' => 'Opens a request for another member to break the blockade in one of your wars, and notifies the members best placed to help. One active request per war.',
            'body' => [
                'war_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your active wars in which the opponent holds the naval blockade. Take it from `blockaded_wars`.', 'example' => 2456789],
                'note' => ['type' => 'string', 'description' => 'Context for whoever helps, up to 255 characters.', 'example' => 'Need a naval break before the next turn change'],
                'deadline_hours' => ['type' => 'integer', 'description' => 'How long the request stays open, 1 to 24 hours.', 'default' => 6],
            ],
            'response' => ['data' => $reliefRequest],
            'errors' => [
                '422' => 'A field is invalid; the war is not an active war in which your opponent blockades you (`errors.war_id`); you already have an active request for this war (`errors.pending`); or you cannot use blockade relief (`errors.membership`).',
            ],
        ],
        'api.v1.defense.blockade-relief.claim' => [
            'summary' => 'Claim a blockade relief request',
            'description' => 'Tells the alliance you will break the blockade. This is a coordination signal only: the site never declares a war for you. Recheck the war before acting.',
            'path' => [
                'blockadeReliefRequest' => ['type' => 'integer', 'description' => 'Relief request ID, from `available_requests`.', 'example' => 6],
            ],
            'response_status' => 200,
            'response' => [
                'data' => [
                    ...$reliefRequest,
                    'id' => 6,
                    'status' => 'claimed',
                    'requester' => $helper,
                    'claimed_by' => $nation,
                    'claimed_at' => '2026-12-17T14:05:00+00:00',
                ],
            ],
            'errors' => [
                '404' => 'No relief request has that ID.',
                '422' => '`errors.claim` says why: someone already claimed it or it has ended, the blockade is no longer active, or your nation does not qualify to take it. `errors.membership` means you cannot use blockade relief at all.',
            ],
            'notes' => ['If you later stop qualifying (for example you fill your war slots), the request reopens for others.'],
        ],
        'api.v1.defense.blockade-relief.cancel' => [
            'summary' => 'Cancel your blockade relief request',
            'description' => 'Withdraws a relief request you opened, whether or not someone has claimed it.',
            'path' => [
                'blockadeReliefRequest' => ['type' => 'integer', 'description' => 'ID of a relief request you opened.', 'example' => 5],
            ],
            'response_status' => 200,
            'response' => [
                'data' => [
                    ...$reliefRequest,
                    'status' => 'cancelled',
                    'is_active' => false,
                    'cancelled_at' => '2026-12-17T14:10:00+00:00',
                    'resolution_reason' => 'requester_cancelled',
                ],
            ],
            'errors' => [
                '404' => 'No relief request has that ID, or it was opened by someone else.',
                '422' => 'The request has already ended (`errors.request`), or you cannot use blockade relief (`errors.membership`).',
            ],
        ],
    ],
];
