<?php

$war = [
    'id' => 2451987,
    'started_at' => '2026-12-16T08:14:02+00:00',
    'war_type' => 'ORDINARY',
    'turns_left' => 48,
    'our_side' => 'attacker',
    'attacker' => ['nation_id' => 123456, 'leader_name' => 'Ada', 'alliance' => ['id' => 877, 'name' => 'Our Alliance']],
    'defender' => ['nation_id' => 654321, 'leader_name' => 'Borg', 'alliance' => ['id' => 4242, 'name' => 'Rose']],
    'attacker_points' => 3,
    'defender_points' => 5,
    'attacker_resistance' => 80,
    'defender_resistance' => 60,
];

$noRaidEntry = [
    'id' => 7,
    'alliance_id' => 9911,
    'alliance_name' => 'Friendly Micro',
    'created_at' => '2026-11-02T19:40:11+00:00',
];

$raidPolicy = [
    'top_alliance_cap' => 25,
    'no_raid_list' => [$noRaidEntry],
];

$prediction = [
    'id' => 5120,
    'war_id' => 2451990,
    'attacker_nation_id' => 123456,
    'attacker' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'target_nation_id' => 700123,
    'target' => ['id' => 700123, 'leader_name' => 'Idle Ivan', 'nation_name' => 'Sleepy Hollow'],
    'declared_at' => '2026-12-15T21:03:44+00:00',
    'expected_net' => 4200000.0,
    'expected_net_low' => 2100000.0,
    'expected_net_high' => 6900000.0,
    'actual_net' => 3875000.0,
    'outcome_status' => 'won',
    'capture_status' => 'ready',
    'confidence' => 'medium',
    'finder_rank' => 2,
    'model_version' => 'raid-v4',
];

$trackedAlliance = [
    'id' => 3,
    'alliance_id' => 4242,
    'alliance_name' => 'Rose',
    'created_at' => '2026-12-01T10:00:00+00:00',
];

return [
    'key' => 'staff-wars-raids',
    'title' => 'Wars, raids and beige alerts',
    'audience' => 'staff',
    'order' => 80,
    'summary' => 'The alliance\'s active wars, the raid rules (no-raid list and top alliance cap), how accurate raid predictions have been, and the enemy alliances watched for nations leaving beige.',
    'endpoints' => [
        'api.v1.staff.wars.index' => [
            'summary' => 'List active wars and war figures',
            'description' => 'Everything the staff wars page shows: every active war that involves a member of your alliance, plus the totals and chart figures for the last 7 and 30 days.',
            'response' => [
                'data' => [
                    'stats' => [
                        'active_wars' => 14,
                        'wars_last_7_days' => 31,
                        'average_duration_days' => 2.4,
                        'money_looted_last_7_days' => 48250000.0,
                    ],
                    'war_types' => [['war_type' => 'ORDINARY', 'count' => 9], ['war_type' => 'RAID', 'count' => 5]],
                    'war_starts_last_30_days' => [['date' => '2026-12-15', 'count' => 4], ['date' => '2026-12-16', 'count' => 6]],
                    'top_nations' => [['nation_id' => 123456, 'active_wars' => 5]],
                    'active_wars_by_member' => [['leader_name' => 'Ada', 'active_wars' => 5]],
                    'resources_used_last_30_days' => ['gasoline' => 81200.0, 'munitions' => 90450.0, 'steel' => 12300.0, 'aluminum' => 9100.0],
                    'damage_last_30_days' => [
                        'infra_destroyed_value' => ['dealt' => 310500000.0, 'taken' => 120750000.0],
                        'soldiers' => ['dealt' => 1840000.0, 'taken' => 910000.0],
                        'tanks' => ['dealt' => 61000.0, 'taken' => 44000.0],
                        'aircraft' => ['dealt' => 5200.0, 'taken' => 3100.0],
                        'ships' => ['dealt' => 410.0, 'taken' => 260.0],
                    ],
                    'sides_last_30_days' => ['aggressor' => 73, 'defender' => 41],
                    'wars' => [$war],
                ],
            ],
            'notes' => [
                'The list is not paginated: it holds every active war, newest first, exactly as the page does.',
                'A war counts when the member on your side is not an applicant. `our_side` says which side that member is on.',
                'Everything except `wars` and `active_wars_by_member` is cached for up to five minutes, so the totals can lag slightly behind the list.',
                '`damage_last_30_days` compares what your members dealt with what they took: infrastructure value in dollars, and units lost for the unit rows.',
                'A `leader_name` or `alliance` is `null` when that nation or alliance has not been synced.',
            ],
        ],
        'api.v1.staff.raids.index' => [
            'summary' => 'Get the raid rules',
            'description' => 'The two rules staff control for the raid finder: how many of the top alliances by score are off limits, and the alliances on the no-raid list.',
            'response' => ['data' => $raidPolicy],
            'notes' => [
                'Members of the listed alliances, of the top `top_alliance_cap` alliances by score, and of alliances that hold a treaty with one of those top alliances never appear as raid targets.',
                '`alliance_name` is `null` when the alliance is no longer known.',
            ],
        ],
        'api.v1.staff.raids.assessment' => [
            'summary' => 'Get the raid prediction assessment',
            'description' => 'How well the raid finder predicted real raids over the last 30 days, together with every recorded prediction, newest first. `data` is the page of predictions; `meta.assessment` is the accuracy report.',
            'query' => [
                'page' => ['type' => 'integer', 'description' => 'Page of predictions to return.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Predictions per page, up to 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$prediction],
                'links' => ['first' => '…?page=1', 'last' => '…?page=9', 'prev' => null, 'next' => '…?page=2'],
                'meta' => [
                    'current_page' => 1,
                    'from' => 1,
                    'last_page' => 9,
                    'per_page' => 25,
                    'to' => 25,
                    'total' => 214,
                    'assessment' => [
                        'window' => ['from' => '2026-11-17T14:00:00+00:00', 'to' => '2026-12-17T14:00:00+00:00', 'days' => 30],
                        'model_versions' => ['raid-v4'],
                        'sample_count' => 162,
                        'capture' => ['total' => 214, 'ready' => 201, 'incomplete' => 9, 'degraded' => 4, 'readiness_percent' => 93.93],
                        'metrics' => [
                            'signed_error' => -182000.5,
                            'mean_absolute_error' => 1240000.0,
                            'range_coverage' => ['covered' => 118, 'eligible' => 160, 'percent' => 73.75],
                            'duration_error_hours' => 3.2,
                            'victory_calibration' => ['sample_count' => 162, 'predicted_percent' => 88.1, 'actual_percent' => 84.6],
                        ],
                        'breakdowns' => ['activity' => ['…' => '…'], 'observation_age' => ['…' => '…'], 'confidence' => ['…' => '…'], 'competition' => ['…' => '…']],
                        'ranking' => ['buckets' => ['1_5' => ['count' => 97, 'mean_expected_net' => 5100000.0, 'mean_actual_net' => 4800000.0]], 'top5_share' => 59.88],
                        'estimator' => ['sample_count' => 4012, 'median_ratio' => 0.97, 'median_absolute_percent_error' => 31.4, 'interval_coverage_percent' => 78.2],
                    ],
                ],
            ],
            'notes' => [
                'Money figures are dollars. `actual_net` stays `null` until the war has ended and its result has been worked out.',
                'A signed error is the real result minus the prediction, so a positive number means the finder was too cautious.',
                '`outcome_status` is `open`, `won`, `lost`, `peace` or `expired`. `capture_status` is `ready`, `degraded` or `incomplete` and says how complete the snapshot taken at declaration was.',
                'The example shortens `meta.assessment`; the real report has more keys under `metrics`, `breakdowns`, `ranking` and `estimator`. It is recalculated on every call.',
                'This needs the diagnostics permission, not the raid permissions.',
            ],
        ],
        'api.v1.staff.raids.no-raid.store' => [
            'summary' => 'Add an alliance to the no-raid list',
            'body' => [
                'alliance_id' => ['type' => 'integer', 'required' => true, 'description' => 'In-game ID of the alliance to protect. It must be an alliance the site has synced.', 'example' => 9911],
            ],
            'response' => ['data' => $noRaidEntry],
            'errors' => ['422' => 'The alliance is unknown or is already on the list.'],
            'notes' => ['The raid finder drops the alliance\'s members from its results straight away.'],
        ],
        'api.v1.staff.raids.no-raid.destroy' => [
            'summary' => 'Remove an alliance from the no-raid list',
            'path' => [
                'noRaidEntry' => ['type' => 'integer', 'description' => 'The `id` of the list entry, not the alliance ID.', 'example' => 7],
            ],
            'response' => ['data' => ['id' => 7, 'deleted' => true]],
            'errors' => ['404' => 'There is no list entry with that ID.'],
        ],
        'api.v1.staff.raids.top-cap.update' => [
            'summary' => 'Set the top alliance cap',
            'description' => 'Changes how many of the highest-scoring alliances are protected from raids. Returns the raid rules as they now stand.',
            'body' => [
                'top_cap' => ['type' => 'integer', 'required' => true, 'description' => 'Number of top alliances to protect, from 1 to 1000.', 'example' => 25],
            ],
            'response' => ['data' => $raidPolicy],
            'errors' => ['422' => '`top_cap` is missing, not a whole number, or outside 1 to 1000.'],
        ],
        'api.v1.staff.beige-alerts.index' => [
            'summary' => 'Get beige alerts',
            'description' => 'The alliances being watched for beige and every one of their nations that is in beige right now, soonest to leave first.',
            'response' => [
                'data' => [
                    'enabled' => true,
                    'discord_channel_id' => '123456789012345678',
                    'server_time' => '2026-12-17T13:42:10+00:00',
                    'next_turn_change_at' => '2026-12-17T14:00:00+00:00',
                    'stats' => ['tracked_alliances' => 1, 'beige_nations' => 2, 'leaving_next_turn' => 1, 'average_score' => 3120.44],
                    'beige_turns_breakdown' => [['beige_turns' => 1, 'nations' => 1], ['beige_turns' => 6, 'nations' => 1]],
                    'tracked_alliances' => [[...$trackedAlliance, 'beige_nations' => 2, 'leaving_next_turn' => 1]],
                    'beige_nations' => [[
                        'nation_id' => 654321,
                        'leader_name' => 'Borg',
                        'nation_name' => 'Cube',
                        'alliance_id' => 4242,
                        'alliance_name' => 'Rose',
                        'num_cities' => 18,
                        'score' => 3410.2,
                        'beige_turns' => 1,
                        'estimated_exit_at' => '2026-12-17T14:00:00+00:00',
                        'military' => ['soldiers' => 270000, 'tanks' => 22500, 'aircraft' => 1350, 'ships' => 90],
                    ]],
                ],
            ],
            'notes' => [
                'A turn is two hours. `estimated_exit_at` is the turn change at which the nation leaves beige if nothing extends it.',
                '`enabled` and `discord_channel_id` are the alert settings. They are shown here but can only be changed on the website. `discord_channel_id` is `null` when no channel is set.',
                '`military` is `null` when the nation\'s military has not been synced.',
                'The lists are not paginated.',
            ],
        ],
        'api.v1.staff.beige-alerts.alliances.store' => [
            'summary' => 'Track an alliance for beige alerts',
            'body' => [
                'alliance_id' => ['type' => 'integer', 'required' => true, 'description' => 'In-game ID of the alliance to watch. It must be an alliance the site has synced.', 'example' => 4242],
            ],
            'response' => ['data' => $trackedAlliance],
            'errors' => ['422' => 'The alliance is unknown or is already tracked.'],
        ],
        'api.v1.staff.beige-alerts.alliances.destroy' => [
            'summary' => 'Stop tracking an alliance',
            'path' => [
                'beigeAlertAlliance' => ['type' => 'integer', 'description' => 'The `id` of the tracked-alliance entry, not the alliance ID.', 'example' => 3],
            ],
            'response' => ['data' => ['id' => 3, 'deleted' => true]],
            'errors' => ['404' => 'There is no tracked-alliance entry with that ID.'],
        ],
    ],
];
