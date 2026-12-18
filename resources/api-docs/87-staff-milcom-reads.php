<?php

return (static function (): array {
    $nation = static fn (int $id, string $nationName, string $leaderName, array $alliance, array $military = []): array => [
        'id' => $id,
        'nation_name' => $nationName,
        'leader_name' => $leaderName,
        'alliance_id' => $alliance['id'],
        'alliance' => $alliance,
        'score' => 3120.5,
        'num_cities' => 19,
        'cities' => 19,
        'beige_turns' => 0,
        'vacation_mode_turns' => 0,
        'soldiers' => $military[0] ?? null,
        'tanks' => $military[1] ?? null,
        'aircraft' => $military[2] ?? null,
        'ships' => $military[3] ?? null,
    ];

    $friendlyAlliance = ['id' => 877, 'name' => 'Rose Guard', 'acronym' => 'RG'];
    $enemyAlliance = ['id' => 1290, 'name' => 'Iron Pact', 'acronym' => 'IP'];

    $operationRow = [
        'id' => 14,
        'name' => 'Coalition Dawn',
        'type' => 'plan',
        'status' => 'review',
        'current_stage' => 'staffing',
        'doctrine_version' => 'fixed-v1',
        'generation_version' => 6,
        'deadline_at' => '2026-12-19T18:00:00.000000Z',
        'updated_at' => '2026-12-17T15:02:10.000000Z',
        'objectives_count' => 42,
        'objectives_attention' => 5,
        'coverage_percent' => 88.1,
    ];

    $objectiveRow = [
        'id' => 231,
        'operation_id' => 14,
        'target_nation_id' => 612398,
        'target_name' => 'Ironhold',
        'leader_name' => 'Marcus Vale',
        'alliance_name' => 'Iron Pact',
        'target' => $nation(612398, 'Ironhold', 'Marcus Vale', $enemyAlliance),
        'priority_tier' => 'critical',
        'priority_score' => 71.5,
        'minimum_team_depth' => 2,
        'desired_team_depth' => 3,
        'staffed_depth' => 2,
        'assigned_nations' => [
            ['id' => 512044, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada', 'status' => 'proposed', 'declared_war_id' => null],
            ['id' => 498201, 'nation_name' => 'Hopperton', 'leader_name' => 'Grace', 'status' => 'proposed', 'declared_war_id' => null],
        ],
        'warning_count' => 1,
        'warning_summary' => '1 assigned nation has no linked Discord account.',
        'attack_count' => 0,
        'successful_attack_count' => 0,
        'first_hit_overdue' => false,
        'declaration_overdue' => false,
        'declaration_overdue_at' => null,
        'recommendation_refresh_at' => null,
        'recommendation_trigger' => null,
        'status' => 'review',
        'war_type' => 'ORDINARY',
        'war_reason' => 'Alliance operations',
        'deadline_at' => '2026-12-19T18:00:00.000000Z',
        'generation_version' => 6,
        'updated_at' => '2026-12-17T15:02:10.000000Z',
    ];

    $assignmentRow = [
        'id' => 903,
        'friendly_nation_id' => 512044,
        'friendly' => $nation(512044, 'Lovelace', 'Ada', $friendlyAlliance),
        'score' => 88.5,
        'pair_score' => 88.5,
        'confidence' => 99,
        'rank' => 1,
        'status' => 'proposed',
        'locked' => false,
    ];

    $assignmentDetail = [
        ...$assignmentRow,
        'friendly' => $nation(512044, 'Lovelace', 'Ada', $friendlyAlliance, [150000, 10000, 1200, 120]),
        'offensive_capacity' => 5,
        'offensive_wars' => 1,
        'reserved_slots' => 0,
        'offensive_slots_available' => 4,
        'discord_linked' => false,
    ];

    $event = [
        'id' => 1840,
        'type' => 'operation.scope_committed',
        'title' => 'Alliances and targets saved',
        'source' => 'officer',
        'payload' => ['friendly_alliances' => 1, 'enemy_alliances' => 1, 'targets' => 42, 'generation_version' => 2],
        'occurred_at' => '2026-12-17T14:05:42.000000Z',
        'relative_time' => '2 hours ago',
        'dismissed_at' => null,
        'dismissed_by_user_id' => null,
    ];

    $objectiveDetail = [
        ...$objectiveRow,
        'target' => $nation(612398, 'Ironhold', 'Marcus Vale', $enemyAlliance, [80000, 5000, 700, 60]),
        'recommendation_refresh_at' => '2026-12-17T14:58:03.000000Z',
        'recommendation_trigger' => 'officer',
        'operation' => ['id' => 14, 'name' => 'Coalition Dawn', 'type' => 'plan', 'status' => 'review', 'generation_version' => 6],
        'assignments' => [$assignmentDetail],
        'dispatch' => null,
        'recommendation' => [
            'run_id' => 57,
            'status' => 'succeeded',
            'progress_percent' => 100,
            'trigger' => 'officer',
            'requested_at' => '2026-12-17T14:57:40.000000Z',
            'refreshed_at' => '2026-12-17T14:58:03.000000Z',
            'team_score' => 88,
            'confidence' => 100,
            'proposed_team' => [$assignmentDetail],
            'alternatives' => [[
                'nation_ids' => [498201],
                'team_score' => 84,
                'score' => 84,
                'partial' => false,
                'team' => [$nation(498201, 'Hopperton', 'Grace', $friendlyAlliance, [145000, 9500, 1150, 110])],
            ]],
            'blockers' => [],
            'warnings' => [[
                'code' => 'missing_discord_link',
                'message' => 'This nation has no linked Discord account.',
                'context' => ['nation_id' => 512044, 'nation_name' => 'Lovelace'],
            ]],
            'explanations' => [],
            'snapshot_at' => '2026-12-17 14:58:01',
            'snapshot_relative_time' => '1 hour ago',
        ],
        'preflight' => [
            ['label' => 'Team size', 'status' => 'ready', 'detail' => '2 assigned, 2 required'],
            ['label' => 'Slots for Lovelace', 'status' => 'ready', 'detail' => '1 active, 0 reserved, 5 total'],
            ['label' => 'Data age', 'status' => 'ready', 'detail' => 'Updated 2026-12-17 14:58:01'],
            ['label' => 'Discord accounts', 'status' => 'warning', 'detail' => 'Add a reason for any missing accounts'],
            ['label' => 'Discord forum', 'status' => 'ready', 'detail' => 'Forum is set'],
        ],
        'events' => [[...$event, 'id' => 1852, 'type' => 'recommendation.queued', 'title' => 'Team building queued', 'payload' => ['run_id' => 57, 'trigger' => 'officer']]],
    ];

    $incidentRow = [
        'id' => 66,
        'war_id' => 2210457,
        'status' => 'countering',
        'handling_state' => 'countering',
        'detected_at' => '2026-12-17T13:48:00.000000Z',
        'detected_relative_time' => '10 minutes ago',
        'aggressor' => [...$nation(612398, 'Ironhold', 'Marcus Vale', $enemyAlliance), 'alliance' => null],
        'attacked' => [...$nation(512044, 'Lovelace', 'Ada', $friendlyAlliance), 'alliance' => null],
        'objective' => [
            'id' => 240,
            'status' => 'review',
            'generation_version' => 1,
            'deadline_at' => '2026-12-17T14:18:00.000000Z',
            'declaration_overdue' => false,
            'declaration_overdue_at' => null,
            'recommendation_refresh_at' => '2026-12-17T13:48:20.000000Z',
            'recommendation_trigger' => 'incoming_war',
            'operation' => ['generation_version' => 1],
        ],
        'coverage_reason' => null,
    ];

    $cursorMeta = ['per_page' => 50, 'next_cursor' => null, 'previous_cursor' => null];
    $cursorLinks = ['next' => null, 'previous' => null];
    $generated = ['generated_at' => '2026-12-17T15:30:00+00:00'];

    $limit = static fn (int $default): array => ['type' => 'integer', 'description' => 'Rows per page, 1 to 50.', 'default' => $default];
    $cursor = ['type' => 'string', 'description' => 'Value of `meta.next_cursor` or `meta.previous_cursor` from the previous page.'];
    $off = 'Military operations are switched off on this site (`error.code` is `milcom_v2_disabled` or `milcom_rules_contract_unverified`).';

    return [
        'key' => 'staff-milcom-reads',
        'title' => 'Military operations: dashboard and lookups',
        'audience' => 'staff',
        'order' => 87,
        'summary' => 'Read the state of military operations. The dashboard gives the headline numbers and the problems that need an officer; the lists and detail endpoints return operations, their objectives (targets) and assignments (who attacks whom). An incident is an attack on one of your members: the site records it and, when counter monitoring is on, opens a counter operation with a suggested team. An event is one entry in the activity log, such as "team building queued" or a raid-policy alert. '
            .'Lists use cursor paging: pass `meta.next_cursor` back as `cursor` and stop when it is null. Nation rows are deliberately small and never carry resources, Discord names or sign-in data. The whole group answers 503 while military operations are switched off.',
        'endpoints' => [
            'api.milcom.dashboard' => [
                'summary' => 'Get the military dashboard',
                'description' => 'Returns the headline counts, the open problems that need an officer (`exceptions`) and the operations that are currently in progress.',
                'response' => [
                    'data' => [
                        'summary' => [
                            'urgent_counters' => 1,
                            'critical_gaps' => 1,
                            'stale_runs' => 0,
                            'discord_failures' => 0,
                            'overdue_declarations' => 0,
                            'live_operations' => 1,
                        ],
                        'exceptions' => [
                            [
                                'type' => 'counter',
                                'severity' => 'error',
                                'title' => 'Counter Ironhold',
                                'title_prefix' => 'Counter',
                                'nation_id' => 612398,
                                'nation_name' => 'Ironhold',
                                'description' => 'Lovelace needs a counter team.',
                                'description_nation_id' => 512044,
                                'description_nation_name' => 'Lovelace',
                                'description_suffix' => 'needs a counter team.',
                                'detected_at' => '2026-12-17T13:48:00.000000Z',
                                'url' => 'https://nexus.example/admin/milcom/counters?incident=66',
                            ],
                            [
                                'type' => 'raid_policy',
                                'severity' => 'error',
                                'event_id' => 1861,
                                'title' => 'Raid policy violation',
                                'description' => 'Hopperton declared war on Stonegate.',
                                'attacker_nation_id' => 498201,
                                'attacker_nation_name' => 'Hopperton',
                                'defender_nation_id' => 633110,
                                'defender_nation_name' => 'Stonegate',
                                'reasons' => [[
                                    'code' => 'top_alliance_cap',
                                    'message' => 'Iron Pact is protected by the top 10 alliance cap (ranked #9 by score).',
                                    'context' => ['alliance_id' => 1290, 'score_rank' => 9, 'top_alliance_cap' => 10],
                                ]],
                                'detected_at' => '2026-12-17T15:12:00.000000Z',
                                'url' => 'https://politicsandwar.com/nation/war/timeline/war=2210512',
                                'dismiss_url' => '/api/v1/milcom/events/1861/dismiss',
                            ],
                        ],
                        'operations' => [$operationRow],
                    ],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['503' => $off],
                'notes' => [
                    'Exception types: `counter` (a member was attacked and has no counter team), `coverage` (a critical target is short of attackers), `discord` (a war room failed to create), `conflict` (a nation is over its attack slots) and `raid_policy` (a member declared a war the raid rules forbid).',
                    'The fields of an exception differ by type. `url` is a staff web page, or the in-game war timeline for `raid_policy`.',
                ],
            ],
            'api.milcom.alliances.index' => [
                'summary' => 'Search alliances',
                'description' => 'Finds alliances by name, acronym or ID, best ranked first. Use it to get the alliance IDs a plan\'s scope needs.',
                'query' => [
                    'q' => ['type' => 'string', 'description' => 'Name, acronym or ID to search for, 2 to 100 characters. Required unless `ids` is sent.', 'example' => 'Rose'],
                    'ids' => ['type' => 'string', 'description' => 'Alliance IDs to look up, comma-separated, at most 100. Required unless `q` is sent.'],
                    'limit' => ['type' => 'integer', 'description' => 'Maximum results, 1 to 20.', 'default' => 12],
                ],
                'response' => [
                    'data' => ['alliances' => [[
                        'id' => 877,
                        'name' => 'Rose Guard',
                        'acronym' => 'RG',
                        'flag' => 'https://politicsandwar.com/uploads/rose-guard.png',
                        'rank' => 4,
                        'score' => 412550.75,
                        'average_score' => 2947.37,
                        'member_count' => 140,
                        'url' => 'https://politicsandwar.com/alliance/id=877',
                    ]]],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['422' => 'Neither `q` nor `ids` was sent, or `q` is shorter than 2 characters.', '503' => $off],
                'notes' => ['`member_count` counts full members only, not applicants.'],
            ],
            'api.milcom.operations.index' => [
                'summary' => 'List operations',
                'description' => 'Returns operations of every status, most recently changed first.',
                'query' => [
                    'type' => ['type' => 'string', 'description' => 'Only this kind of operation.', 'enum' => ['plan', 'counter']],
                    'status' => ['type' => 'string', 'description' => 'Only operations in this status.', 'enum' => ['draft', 'generating', 'review', 'dispatching', 'active', 'completed', 'archived', 'failed']],
                    'search' => ['type' => 'string', 'description' => 'Part of the operation name.'],
                    'limit' => $limit(25),
                    'cursor' => $cursor,
                ],
                'response' => [
                    'data' => ['operations' => [$operationRow]],
                    'meta' => [...$cursorMeta, 'per_page' => 25],
                    'links' => $cursorLinks,
                ],
                'errors' => ['503' => $off],
                'notes' => [
                    '`objectives_attention` counts objectives still waiting for a decision (`pending`, `review` or `blocked`).',
                    '`coverage_percent` is assigned attackers against the attackers wanted across all objectives.',
                ],
            ],
            'api.milcom.operations.show' => [
                'summary' => 'Get one operation',
                'description' => 'Returns the operation with a coverage summary: how well its targets are staffed and what still blocks finalizing the wave.',
                'path' => ['operation' => ['type' => 'integer', 'description' => 'Operation ID.', 'example' => 14]],
                'response' => [
                    'data' => [
                        'operation' => $operationRow,
                        'summary' => [
                            'objective_count' => 42,
                            'critical_minimum_coverage_percent' => 83.3,
                            'critical_gaps' => 1,
                            'desired_depth_percent' => 88.1,
                            'member_utilization_percent' => 46.5,
                            'conflicts' => 0,
                            'unstaffed' => 2,
                            'needs_attention' => 5,
                            'auto_hold_on_finalize' => 2,
                            'finalize_review_required' => 3,
                            'late_first_hits' => 0,
                            'live_alerts' => 5,
                            'approved' => 37,
                            'waiting_to_declare' => 0,
                            'engaged' => 0,
                            'finished' => 0,
                            'in_game_pending' => 0,
                            'in_game_sent' => 0,
                            'in_game_failed' => 0,
                        ],
                    ],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['404' => 'No operation has this ID.', '503' => $off],
                'notes' => [
                    'Take `operation.generation_version` from here for your next write.',
                    '`finalize_review_required` must reach 0 before the wave can be finalized. `auto_hold_on_finalize` is how many targets without a team will be moved to hold when you finalize.',
                    'The scope (alliances and nations) is not part of this answer.',
                ],
            ],
            'api.milcom.operations.objectives.index' => [
                'summary' => 'List an operation\'s objectives',
                'description' => 'Returns the targets of an operation, highest priority first, each with up to five assigned nations.',
                'path' => ['operation' => ['type' => 'integer', 'description' => 'Operation ID.', 'example' => 14]],
                'query' => [
                    'filter' => [
                        'type' => 'string',
                        'description' => 'Which objectives to return. `needs_attention` is those waiting for a decision or late on their first attack; `finished` is completed, cancelled and expired ones.',
                        'enum' => ['needs_attention', 'all', 'critical', 'blocked', 'approved', 'dispatched', 'engaged', 'finished'],
                        'default' => 'needs_attention',
                    ],
                    'tier' => ['type' => 'string', 'description' => 'Only this priority tier.', 'enum' => ['critical', 'high', 'standard', 'hold']],
                    'search' => ['type' => 'string', 'description' => 'Part of the target\'s nation or leader name.'],
                    'limit' => $limit(50),
                    'cursor' => $cursor,
                ],
                'response' => [
                    'data' => ['objectives' => [$objectiveRow]],
                    'meta' => [...$cursorMeta, 'next_cursor' => 'eyJwcmlvcml0eV9zY29yZSI6NzEuNSwiaWQiOjIzMX0'],
                    'links' => ['next' => 'https://nexus.example/api/v1/milcom/operations/14/objectives?cursor=eyJwcmlvcml0eV9zY29yZSI6NzEuNSwiaWQiOjIzMX0', 'previous' => null],
                ],
                'errors' => ['404' => 'No operation has this ID.', '503' => $off],
                'notes' => [
                    'Without `filter` you only get objectives that need attention. Send `filter=all` to get every objective.',
                    'Military counts on `target` are null in this list. Read one objective to get the counts from the latest recommendation run.',
                    '`staffed_depth` counts assignments that are not released or failed.',
                ],
            ],
            'api.milcom.operations.assignments.index' => [
                'summary' => 'List an operation\'s assignments',
                'description' => 'Returns every assignment in the operation, oldest first, with the friendly nation and its match score.',
                'path' => ['operation' => ['type' => 'integer', 'description' => 'Operation ID.', 'example' => 14]],
                'query' => [
                    'status' => ['type' => 'string', 'description' => 'Only assignments in this status.', 'enum' => ['proposed', 'approved', 'dispatched', 'engaged', 'completed', 'released', 'failed']],
                    'limit' => $limit(50),
                    'cursor' => $cursor,
                ],
                'response' => [
                    'data' => ['assignments' => [$assignmentRow]],
                    'meta' => $cursorMeta,
                    'links' => $cursorLinks,
                ],
                'errors' => ['404' => 'No operation has this ID.', '503' => $off],
                'notes' => ['Rows do not say which objective they belong to. To see teams per target, list the objectives or read one objective.'],
            ],
            'api.milcom.objectives.show' => [
                'summary' => 'Get one objective',
                'description' => 'Returns a target with its full team, the latest recommendation (proposed team, alternatives, blockers and warnings), the checks an approval would run (`preflight`), the state of its Discord room (`dispatch`) and its 20 most recent events.',
                'path' => ['objective' => ['type' => 'integer', 'description' => 'Objective ID.', 'example' => 231]],
                'response' => [
                    'data' => ['objective' => $objectiveDetail],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['404' => 'No objective has this ID.', '503' => $off],
                'notes' => [
                    'Military counts here are the snapshot the recommendation run used, not live numbers. `recommendation.snapshot_at` says how old they are.',
                    'The position of an entry in `recommendation.alternatives` is the `alternative_index` used to switch teams.',
                    '`dispatch` is null until a Discord room was requested. Afterwards it holds `id`, `version`, `status`, `queue_id`, `error`, `failed_at` and `can_retry`.',
                    '`preflight` rows have the status `ready`, `warning` or `failed`.',
                ],
            ],
            'api.milcom.incidents.index' => [
                'summary' => 'List incidents',
                'description' => 'Returns attacks on your members, oldest first, each with the counter objective opened for it.',
                'query' => [
                    'filter' => [
                        'type' => 'string',
                        'description' => 'Which incidents to return. `urgent` is new ones and those being countered; `all` is everything not resolved or ignored; `overdue` is counters whose attackers have not declared in time.',
                        'enum' => ['urgent', 'all', 'covered_by_plan', 'blocked', 'recommending', 'overdue'],
                        'default' => 'urgent',
                    ],
                    'search' => ['type' => 'string', 'description' => 'Part of the nation or leader name of either side.'],
                    'limit' => $limit(50),
                    'cursor' => $cursor,
                ],
                'response' => [
                    'data' => ['incidents' => [$incidentRow]],
                    'meta' => $cursorMeta,
                    'links' => $cursorLinks,
                ],
                'errors' => ['503' => $off],
                'notes' => [
                    'Incident statuses: `new`, `covered_by_plan` (the aggressor is already a target in a plan), `countering`, `resolved`, `ignored`.',
                    '`objective` is null when no counter was opened, for example while counter monitoring is off.',
                ],
            ],
            'api.milcom.incidents.show' => [
                'summary' => 'Get one incident',
                'description' => 'Returns the incident with its counter objective in full, in the same shape as reading one objective, plus the incident\'s events.',
                'path' => ['incident' => ['type' => 'integer', 'description' => 'Incident ID.', 'example' => 66]],
                'response' => [
                    'data' => ['incident' => [
                        ...$incidentRow,
                        'objective' => [
                            ...$objectiveDetail,
                            'id' => 240,
                            'operation_id' => 19,
                            'operation' => ['id' => 19, 'name' => 'Counter: Ironhold', 'type' => 'counter', 'status' => 'active', 'generation_version' => 1],
                            'recommendation_trigger' => 'incoming_war',
                        ],
                        'events' => [],
                    ]],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['404' => 'No incident has this ID.', '503' => $off],
                'notes' => ['To act on the counter, use the objective endpoints with `objective.id` and the `generation_version` in `objective.operation`.'],
            ],
            'api.milcom.recommendation-runs.show' => [
                'summary' => 'Check a recommendation run',
                'description' => 'Returns the progress of a team-building run. Poll it after starting recommendations until `status` is `succeeded` or `failed`.',
                'path' => ['run' => ['type' => 'integer', 'description' => 'Recommendation run ID.', 'example' => 57]],
                'response' => [
                    'data' => ['recommendation_run' => [
                        'id' => 57,
                        'status' => 'running',
                        'progress_percent' => 45,
                        'objectives_total' => 42,
                        'objectives_processed' => 19,
                        'elapsed_ms' => null,
                        'failure_details' => null,
                    ]],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['404' => 'No run has this ID.', '503' => $off],
                'notes' => [
                    'Run statuses: `queued`, `running`, `succeeded`, `failed`, `superseded` (a newer run replaced it).',
                    'Poll every few seconds. Requests count against your normal rate limit.',
                ],
            ],
            'api.milcom.events.index' => [
                'summary' => 'List events',
                'description' => 'Returns the activity log, oldest first. Filter it to one operation, objective or incident, and pass the last ID you saw as `after_id` to fetch only what is new.',
                'query' => [
                    'operation_id' => ['type' => 'integer', 'description' => 'Only events of this operation.', 'example' => 14],
                    'objective_id' => ['type' => 'integer', 'description' => 'Only events of this objective.'],
                    'incident_id' => ['type' => 'integer', 'description' => 'Only events of this incident.'],
                    'after_id' => ['type' => 'integer', 'description' => 'Only events with an ID greater than this.', 'default' => 0],
                    'limit' => ['type' => 'integer', 'description' => 'Maximum events, 1 to 200.', 'default' => 100],
                ],
                'response' => [
                    'data' => ['events' => [$event]],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['503' => $off],
                'notes' => [
                    'This list has no cursor. Page through it with `after_id`.',
                    '`source` says what caused the event, for example `officer`, `system` or `game`. `payload` differs by event type.',
                ],
            ],
            'api.milcom.events.dismiss' => [
                'summary' => 'Dismiss a raid-policy alert',
                'description' => 'Marks a raid-policy violation as handled so it leaves the dashboard for every officer. Only events whose type starts with `war.raid_policy_violation.` can be dismissed.',
                'path' => ['event' => ['type' => 'integer', 'description' => 'Event ID, from `event_id` of a `raid_policy` exception on the dashboard.', 'example' => 1861]],
                'response_status' => 200,
                'response' => [
                    'data' => ['event_id' => 1861, 'dismissed_at' => '2026-12-17T15:31:20+00:00', 'dismissed_by_user_id' => 42],
                    'meta' => ['updated_at' => '2026-12-17T15:31:20+00:00'],
                    'links' => [],
                    'message' => 'Raid-policy alert dismissed.',
                ],
                'errors' => ['404' => 'No event has this ID.', '422' => 'The event is not a raid-policy alert.', '503' => $off],
                'notes' => ['Dismissing twice is safe: the answer keeps the first officer and time.'],
            ],
            'api.milcom.archive.legacy.show' => [
                'summary' => 'Get an old war plan or counter',
                'description' => 'Returns a short read-only summary of a war plan or counter made with the previous war room, kept for history.',
                'path' => [
                    'type' => ['type' => 'string', 'description' => 'What to look up.', 'enum' => ['plans', 'counters'], 'example' => 'plans'],
                    'id' => ['type' => 'integer', 'description' => 'ID of the old plan or counter.', 'example' => 3],
                ],
                'response' => [
                    'data' => [
                        'id' => 3,
                        'name' => 'Legacy Coalition Dawn',
                        'status' => 'archived',
                        'summary' => 'Read-only legacy mass-war plan.',
                        'targets_count' => 38,
                        'assignments_count' => 91,
                        'archived_at' => '2026-08-02T10:00:00.000000Z',
                    ],
                    'meta' => $generated,
                    'links' => [],
                ],
                'errors' => ['404' => 'The type is not `plans` or `counters`, or nothing has this ID.', '503' => $off],
                'notes' => ['For `counters` the answer has `aggressor` (`id`, `nation_name`, `leader_name`), `status`, `summary`, `assignments_count`, `discord_channel_id` and `archived_at` instead.'],
            ],
        ],
    ];
})();
