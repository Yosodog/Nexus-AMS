<?php

$campaign = [
    'id' => 4,
    'name' => 'Operation Nightfall',
    'description' => 'Strip their spies before the blitz',
    'status' => 'active',
    'min_success_chance' => 60.0,
    'created_at' => '2026-12-10T17:00:00+00:00',
    'updated_at' => '2026-12-16T09:30:00+00:00',
];

$campaignAlliance = [
    'id' => 11,
    'alliance_id' => 4242,
    'alliance_name' => 'Rose',
    'role' => 'enemy',
];

$round = [
    'id' => 9,
    'spy_campaign_id' => 4,
    'round_number' => 2,
    'op_type' => 'ASSASSINATE_SPIES',
    'status' => 'assigned',
    'min_success_chance' => 60.0,
    'assignment_count' => 38,
    'average_odds' => 71.4,
    'created_at' => '2026-12-15T20:00:00+00:00',
];

$campaignDetail = [
    ...$campaign,
    'alliances' => [
        ['id' => 10, 'alliance_id' => 877, 'alliance_name' => 'Our Alliance', 'role' => 'ally'],
        $campaignAlliance,
    ],
    'rounds' => [$round],
    'latest_round' => [
        'id' => 9,
        'round_number' => 2,
        'odds' => [92.5, 81.0, 55.25],
        'expected_impact' => [140.0, 96.5, 40.0],
        'assignments_per_attacker' => [['nation_id' => 123456, 'assignments' => 2]],
        'assignments_per_defender' => [['nation_id' => 654321, 'assignments' => 3]],
        'top_targets' => [['defender_leader_name' => 'Borg', 'expected_impact' => 140.0, 'odds' => 92.5]],
    ],
];

$campaignPath = ['spyCampaign' => ['type' => 'integer', 'description' => 'Spy campaign ID.', 'example' => 4]];
$roundPath = ['spyRound' => ['type' => 'integer', 'description' => 'Spy round ID.', 'example' => 9]];
$opTypes = [
    'GATHER_INTELLIGENCE', 'TERRORIZE_CIVILIANS', 'SABOTAGE_SOLDIERS', 'SABOTAGE_TANKS', 'SABOTAGE_AIRCRAFT',
    'SABOTAGE_SHIPS', 'ASSASSINATE_SPIES', 'SABOTAGE_MISSILES', 'SABOTAGE_NUKES',
];

return [
    'key' => 'staff-spies',
    'title' => 'Spy campaigns',
    'audience' => 'staff',
    'order' => 82,
    'summary' => 'Plan coordinated espionage: a campaign names the allied and enemy alliances, each round picks one spy operation, and the site works out which member should hit which target.',
    'endpoints' => [
        'api.v1.staff.spy-campaigns.index' => [
            'summary' => 'List spy campaigns',
            'description' => 'Spy campaigns, newest first, with the counts and latest-round figures the staff list shows.',
            'query' => [
                'page' => ['type' => 'integer', 'description' => 'Page to return.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Campaigns per page, up to 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [[
                    ...$campaign,
                    'alliance_count' => 2,
                    'round_count' => 2,
                    'assignment_count' => 74,
                    'latest_round_average_odds' => 71.4,
                    'high_impact_percent' => 12.2,
                ]],
                'links' => ['first' => '…?page=1', 'last' => '…?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1],
            ],
            'notes' => [
                '`status` is `draft`, `active` or `archived`.',
                '`min_success_chance` is the campaign\'s lowest acceptable success chance in percent, or `null` when none is set.',
                '`assignment_count` covers every round. `latest_round_average_odds` is the average success chance, in percent, of the highest-numbered round. `high_impact_percent` is the share of all assignments that are latest-round assignments with an expected impact above 100.',
            ],
        ],
        'api.v1.staff.spy-campaigns.show' => [
            'summary' => 'Get one spy campaign',
            'description' => 'The campaign with its alliances, its rounds and a breakdown of the latest round.',
            'path' => $campaignPath,
            'response' => ['data' => $campaignDetail],
            'errors' => ['404' => 'There is no spy campaign with that ID.'],
            'notes' => [
                '`latest_round` is the highest-numbered round, or `null` when the campaign has no rounds. `odds` and `expected_impact` hold one value per assignment, in the same order.',
                '`assignments_per_attacker` and `assignments_per_defender` count how many latest-round assignments each nation appears in. `top_targets` are the ten assignments with the highest expected impact.',
                'To read individual assignments call `GET /admin/spy-rounds/{spyRound}`.',
            ],
        ],
        'api.v1.staff.spy-campaigns.store' => [
            'summary' => 'Create a spy campaign',
            'description' => 'Creates an empty draft campaign. Add alliances and rounds afterwards.',
            'body' => [
                'name' => ['type' => 'string', 'required' => true, 'description' => 'Campaign name, up to 255 characters.', 'example' => 'Operation Nightfall'],
                'description' => ['type' => 'string', 'description' => 'What the campaign is for.', 'example' => 'Strip their spies before the blitz'],
                'settings' => ['type' => 'object', 'description' => 'Campaign settings. The one setting is `min_success_chance`: the lowest acceptable success chance in percent, 0 to 100.', 'example' => ['min_success_chance' => 60]],
            ],
            'response' => ['data' => [...$campaign, 'status' => 'draft', 'alliances' => [], 'rounds' => [], 'latest_round' => null]],
            'errors' => ['422' => 'The name is missing or too long, or the success chance is outside 0 to 100.'],
        ],
        'api.v1.staff.spy-campaigns.update' => [
            'summary' => 'Change a spy campaign',
            'description' => 'Changes the name, description, status and minimum success chance. Alliances and rounds have their own endpoints.',
            'path' => $campaignPath,
            'body' => [
                'name' => ['type' => 'string', 'required' => true, 'description' => 'Campaign name, up to 255 characters.', 'example' => 'Operation Nightfall'],
                'status' => ['type' => 'string', 'required' => true, 'description' => 'New status.', 'enum' => ['draft', 'active', 'archived'], 'example' => 'active'],
                'description' => ['type' => 'string', 'description' => 'What the campaign is for. Left out, the description is kept; sent as null, it is cleared.'],
                'settings' => ['type' => 'object', 'description' => 'Campaign settings. The one setting is `min_success_chance`: the lowest acceptable success chance in percent, 0 to 100.', 'example' => ['min_success_chance' => 60]],
            ],
            'response' => ['data' => $campaignDetail],
            'errors' => [
                '404' => 'There is no spy campaign with that ID.',
                '422' => 'The name or status is missing, the status is not one of the listed values, or the success chance is outside 0 to 100.',
            ],
            'notes' => ['Sending `settings` replaces all of the campaign\'s settings; leaving it out keeps them.'],
        ],
        'api.v1.staff.spy-campaigns.alliances.store' => [
            'summary' => 'Add an alliance to a campaign',
            'description' => 'Adds an alliance as an ally, whose members carry out the operations, or as an enemy, whose members are the targets.',
            'path' => $campaignPath,
            'body' => [
                'alliance_id' => ['type' => 'integer', 'required' => true, 'description' => 'In-game ID of the alliance. It must be an alliance the site has synced.', 'example' => 4242],
                'role' => ['type' => 'string', 'required' => true, 'description' => 'Which side the alliance is on.', 'enum' => ['ally', 'enemy'], 'example' => 'enemy'],
            ],
            'response' => ['data' => $campaignAlliance],
            'errors' => [
                '404' => 'There is no spy campaign with that ID.',
                '422' => 'The alliance is unknown, the role is not `ally` or `enemy`, or the alliance is already in this campaign. To switch its side, remove it first.',
            ],
        ],
        'api.v1.staff.spy-campaigns.alliances.destroy' => [
            'summary' => 'Remove an alliance from a campaign',
            'path' => [
                ...$campaignPath,
                'spyCampaignAlliance' => ['type' => 'integer', 'description' => 'The `id` of the entry in the campaign\'s `alliances`, not the alliance ID.', 'example' => 11],
            ],
            'response' => ['data' => ['id' => 11, 'deleted' => true]],
            'errors' => ['404' => 'The campaign does not exist or the entry does not belong to it.'],
            'notes' => ['Assignments already generated are kept until the round is generated again.'],
        ],
        'api.v1.staff.spy-campaigns.rounds.store' => [
            'summary' => 'Add a round to a campaign',
            'description' => 'A round is one wave of a single spy operation. It starts as a draft without assignments; generate them next.',
            'path' => $campaignPath,
            'body' => [
                'op_type' => ['type' => 'string', 'required' => true, 'description' => 'The spy operation every assignment in the round uses.', 'enum' => $opTypes, 'example' => 'ASSASSINATE_SPIES'],
                'round_number' => ['type' => 'integer', 'description' => 'Position of the round, 1 to 255. Left out, the next free number is used.', 'example' => 2],
                'min_success_chance' => ['type' => 'number', 'description' => 'Lowest acceptable success chance in percent for this round, 0 to 100. Left out, the campaign\'s value applies.', 'example' => 60],
            ],
            'response' => ['data' => [...$round, 'status' => 'draft', 'assignment_count' => 0, 'average_odds' => 0.0]],
            'errors' => [
                '404' => 'There is no spy campaign with that ID.',
                '422' => 'The operation is not one of the listed values, the round number is outside 1 to 255 or already used in this campaign, or the success chance is outside 0 to 100.',
            ],
        ],
        'api.v1.staff.spy-rounds.show' => [
            'summary' => 'Get one round with its assignments',
            'description' => 'The round, its odds summary and every assignment: which member spies on which target, the safety level to use and the calculated chance of success.',
            'path' => $roundPath,
            'response' => [
                'data' => [
                    ...$round,
                    'campaign' => ['id' => 4, 'name' => 'Operation Nightfall'],
                    'stats' => ['average_odds' => 71.4, 'high_odds_assignments' => 14, 'low_odds_assignments' => 5],
                    'assignments' => [[
                        'id' => 1502,
                        'attacker' => [
                            'nation_id' => 123456,
                            'leader_name' => 'Ada',
                            'nation_name' => 'Lovelace',
                            'score' => 3541.25,
                            'num_cities' => 21,
                            'spies' => 60,
                            'war_policy' => 'COVERT',
                        ],
                        'defender' => [
                            'nation_id' => 654321,
                            'leader_name' => 'Borg',
                            'nation_name' => 'Cube',
                            'score' => 3410.2,
                            'num_cities' => 18,
                            'spies' => 42,
                            'war_policy' => 'ARCANE',
                        ],
                        'op_type' => 'ASSASSINATE_SPIES',
                        'safety_level' => 2,
                        'calculated_odds' => 92.5,
                        'low_odds' => false,
                        'expected_impact' => 140.0,
                        'policy_synergy' => 1.15,
                    ]],
                ],
            ],
            'errors' => ['404' => 'There is no spy round with that ID.'],
            'notes' => [
                '`status` is `draft`, `assigned` or `completed`.',
                '`safety_level` is the in-game setting to run the operation with: 1 quick and dirty, 2 normal precautions, 3 extremely covert.',
                '`calculated_odds` is the chance of success in percent. `low_odds` is true when it is below the round\'s minimum. `high_odds_assignments` counts assignments at 80 percent or more.',
                '`spies` is `null` when the nation\'s military has not been synced. Spy counts of other alliances are the last values the site saw and can be out of date.',
                'The assignments are not paginated.',
            ],
        ],
        'api.v1.staff.spy-rounds.generate' => [
            'summary' => 'Generate a round\'s assignments',
            'description' => 'Queues the job that pairs members of the allied alliances with targets in the enemy alliances for this round.',
            'path' => $roundPath,
            'response' => ['data' => ['spy_round_id' => 9, 'queued' => true]],
            'response_status' => 202,
            'errors' => ['404' => 'There is no spy round with that ID.'],
            'notes' => [
                'The work happens in the background. Read the round again after a short while to see the assignments.',
                'Generating again replaces the round\'s assignments.',
                'Sending the assignments to members by in-game message is only possible on the website.',
            ],
        ],
    ],
];
