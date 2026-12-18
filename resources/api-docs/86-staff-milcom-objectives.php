<?php

return (static function (): array {
    $objective = [
        'id' => 231,
        'operation_id' => 14,
        'target_nation_id' => 612398,
        'priority_tier' => 'critical',
        'priority_score' => 71.5,
        'desired_team_depth' => 3,
        'minimum_team_depth' => 2,
        'war_type' => 'ORDINARY',
        'war_reason' => 'Alliance operations',
        'deadline_at' => '2026-12-19T18:00:00.000000Z',
        'status' => 'review',
        'source_incident_id' => null,
        'open_key' => null,
        'latest_recommendation_run_id' => 57,
        'generation_version' => 6,
        'dispatch_version' => 0,
        'discord_channel_id' => null,
        'blocker_summary' => null,
        'metadata' => null,
        'approved_at' => null,
        'dispatched_at' => null,
        'engaged_at' => null,
        'completed_at' => null,
        'cancelled_at' => null,
        'expired_at' => null,
        'created_at' => '2026-12-17T14:05:42.000000Z',
        'updated_at' => '2026-12-17T15:02:10.000000Z',
        'declaration_overdue_at' => null,
    ];

    $approved = [
        ...$objective,
        'status' => 'approved',
        'approved_at' => '2026-12-17T15:10:31.000000Z',
        'updated_at' => '2026-12-17T15:10:31.000000Z',
    ];

    $assignment = [
        'id' => 904,
        'objective_id' => 231,
        'friendly_nation_id' => 512044,
        'score' => 93.65,
        'confidence' => 100,
        'rank' => 999,
        'status' => 'proposed',
        'is_locked' => true,
        'override_reason' => 'Officer selected this nation for a specific tactical role.',
        'recommendation_run_id' => 57,
        'declared_war_id' => null,
        'factor_explanations' => [
            'friendly_nation_id' => 512044,
            'target_nation_id' => 612398,
            'score' => 93.65,
            'confidence' => 100,
            'factors' => ['air' => 88.84, 'ground' => 98.37, 'naval' => 99.41, 'readiness' => 90, 'tactical_fit' => 100, 'activity' => 100],
            'warnings' => [],
        ],
        'approved_at' => null,
        'dispatched_at' => null,
        'engaged_at' => null,
        'completed_at' => null,
        'released_at' => null,
        'created_at' => '2026-12-17T15:04:55.000000Z',
        'updated_at' => '2026-12-17T15:04:55.000000Z',
    ];

    $dispatch = [
        'id' => 77,
        'operation_id' => 14,
        'objective_id' => 231,
        'dispatch_version' => 1,
        'status' => 'queued',
        'queue_id' => '01a28709-7dc9-73dd-a922-fb67f11313d1',
        'dedupe_key' => 'milcom-objective:231:room:v1',
        'payload_snapshot' => [
            'dispatch_id' => 77,
            'forum_channel_id' => '223456789012345678',
            'priority_tier' => 'critical',
            'target' => ['id' => 612398, 'leader_name' => 'Marcus Vale', 'nation_name' => 'Ironhold', 'score' => 3120.5, 'cities' => 19],
            'reason' => 'Alliance operations',
            'assigned_members' => [[
                'nation_id' => 512044,
                'leader_name' => 'Ada',
                'nation_name' => 'Lovelace',
                'role' => 'attacker',
                'match_score' => 88.5,
                'discord_id' => '198765432109876543',
                'mention' => '<@198765432109876543>',
            ]],
            'room_name_suggestion' => 'plan-14-marcus-vale-612398',
        ],
        'external_channel_id' => null,
        'errors' => null,
        'queued_at' => '2026-12-17T15:21:07.000000Z',
        'sent_at' => null,
        'archived_at' => null,
        'failed_at' => null,
        'created_at' => '2026-12-17T15:21:07.000000Z',
        'updated_at' => '2026-12-17T15:21:07.000000Z',
    ];

    $envelope = static fn (array $data, string $message, int $generation = 6): array => [
        'data' => $data,
        'meta' => ['generation_version' => $generation],
        'links' => [],
        'message' => $message,
    ];

    $objectivePath = ['objective' => ['type' => 'integer', 'description' => 'Objective ID.', 'example' => 231]];
    $generation = [
        'type' => 'integer',
        'required' => true,
        'description' => 'The `generation_version` of the objective\'s operation as you last read it.',
        'example' => 6,
    ];

    $stale = 'The operation changed since you read it. `blockers[0].code` is `stale_generation` and `meta.generation_version` holds the current value. Read the objective again, then retry.';
    $preflight = 'The final checks failed. `blockers` lists what stops the approval (each with a `code` and a `message`) and `warnings` lists what an `override_reason` would accept.';
    $held = 'Also returned while the operation is frozen by federation: `errors.federation_error` is then `federation_action_required`.';
    $off = 'Military operations are switched off on this site (`error.code` is `milcom_v2_disabled` or `milcom_rules_contract_unverified`).';

    return [
        'key' => 'staff-milcom-objectives',
        'title' => 'Military operations: objectives and teams',
        'audience' => 'staff',
        'order' => 86,
        'summary' => 'Work on one target at a time. An objective is one enemy nation inside an operation, with a priority tier, a wanted team size and a status that moves from `pending` or `review` to `approved`, `dispatched` (its Discord war room exists), `engaged` (a war was declared) and finally `completed`, `cancelled` or `expired`. An assignment is one friendly nation on that objective\'s team. '
            .'Teams normally come from a recommendation run; these endpoints let an officer change the target\'s settings, swap in an alternative team, add or remove a single nation, approve the team, create its Discord room and cancel the target. '
            .'Every write takes the `generation_version` of the operation and answers 409 when it is out of date. Changing a team or a target raises that version, so read `meta.generation_version` after each write. The group answers 503 while military operations are switched off, and 422 while the operation is frozen pending federation action.',
        'endpoints' => [
            'api.milcom.objectives.update' => [
                'summary' => 'Change a target\'s settings',
                'description' => 'Changes the priority, team size, war type, war reason or deadline of an objective that is not approved yet. The objective goes back to `pending` and the plan goes back to the `objectives` stage.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'priority_tier' => ['type' => 'string', 'description' => 'Priority tier. Changing it also resets the team sizes to the tier\'s defaults unless you send them.', 'enum' => ['critical', 'high', 'standard', 'hold'], 'example' => 'high'],
                    'priority_score' => ['type' => 'number', 'description' => 'Ordering score inside the operation, 0 to 99999.99. Higher is handled first.'],
                    'desired_team_depth' => ['type' => 'integer', 'description' => 'How many attackers you want on this target, 0 to 5.', 'example' => 2],
                    'minimum_team_depth' => ['type' => 'integer', 'description' => 'How many attackers are needed before the team can be approved, 0 to 5. Cannot exceed the desired size.', 'example' => 1],
                    'war_type' => ['type' => 'string', 'description' => 'War type to declare.', 'enum' => ['ORDINARY', 'ATTRITION', 'RAID']],
                    'war_reason' => ['type' => 'string', 'description' => 'War reason to declare with, up to 255 characters.'],
                    'deadline_at' => ['type' => 'date-time', 'description' => 'When the war should be declared by.'],
                ],
                'response' => $envelope(
                    ['objective' => [...$objective, 'priority_tier' => 'high', 'desired_team_depth' => 2, 'minimum_team_depth' => 1, 'status' => 'pending', 'generation_version' => 7]],
                    'Target updated.',
                    7,
                ),
                'errors' => [
                    '409' => $stale,
                    '422' => 'The objective is already approved, dispatched or finished, or the minimum team size is larger than the desired size. '.$held,
                    '503' => $off,
                ],
                'notes' => ['This raises `generation_version`. Teams built before the change are no longer current: start a new recommendation run before approving anything in this operation.'],
            ],
            'api.milcom.objectives.approve' => [
                'summary' => 'Approve a target\'s team',
                'description' => 'Runs the final checks on the proposed team, marks the objective and its assignments `approved` and reserves one attack slot for every assigned nation.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'override_reason' => ['type' => 'string', 'description' => 'Why the warnings are acceptable, 10 to 1000 characters. Needed when the team has warnings.', 'example' => 'Officer accepts the missing Discord account linkage.'],
                    'force_partial' => ['type' => 'boolean', 'description' => 'Approve a counter team that is smaller than the minimum size. Also needs an `override_reason`.', 'default' => false],
                ],
                'response_status' => 200,
                'response' => $envelope(['objective' => $approved, 'dispatch' => null, 'warnings' => []], 'Target approved.'),
                'errors' => [
                    '409' => $preflight.' A stale `generation_version` is also a 409, with the `stale_generation` blocker.',
                    '422' => 'Validation failed. '.$held,
                    '503' => $off,
                ],
                'notes' => [
                    'Common blocker codes: `no_assignments`, `minimum_team_depth`, `recommendation_not_current` (build the teams again), `warning_override_required` (send an `override_reason`), `partial_counter_requires_reason`, and game-rule blockers such as `target_beige`. An override reason never bypasses a game rule.',
                    '`data.warnings` lists the warnings that were accepted with your reason.',
                ],
            ],
            'api.milcom.objectives.dispatch' => [
                'summary' => 'Create a target\'s Discord room',
                'description' => 'Queues the Discord war room for this objective. If the team is not approved yet it is approved first, with the same checks as the approve endpoint. The Discord bot creates the room shortly after and the objective moves to `dispatched`.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'override_reason' => ['type' => 'string', 'description' => 'Why the warnings are acceptable, 10 to 1000 characters.'],
                    'force_partial' => ['type' => 'boolean', 'description' => 'Approve a counter team that is smaller than the minimum size.', 'default' => false],
                ],
                'response_status' => 200,
                'response' => $envelope(
                    [
                        'objective' => [...$approved, 'status' => 'dispatched', 'dispatch_version' => 1, 'dispatched_at' => '2026-12-17T15:21:07.000000Z'],
                        'dispatch' => $dispatch,
                        'warnings' => [],
                    ],
                    'Target approved. The Discord room is being created.',
                ),
                'errors' => [
                    '409' => $preflight.' For a plan that is not finalized yet the blocker is `wave_not_finalized`. A stale `generation_version` is also a 409.',
                    '422' => 'No Discord war room forum is set for the operation, or validation failed. '.$held,
                    '503' => $off,
                ],
                'notes' => [
                    'Calling it again returns the same `dispatch` and does not create a second room.',
                    '`dispatch.payload_snapshot` is the full message sent to the Discord bot. It includes the Discord user IDs of the assigned members, so treat the response as sensitive. The example above is shortened.',
                    'Dispatch statuses: `pending`, `queued`, `sent`, `archived`, `failed`.',
                ],
            ],
            'api.milcom.objectives.assignments.update' => [
                'summary' => 'Switch to an alternative team',
                'description' => 'Replaces the proposed team with one of the alternatives the recommendation run offered (see `recommendation.alternatives` when reading the objective). The objective moves to `review`.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'alternative_index' => ['type' => 'integer', 'required' => true, 'description' => 'Position of the alternative in `recommendation.alternatives`, starting at 0. At most 2.', 'example' => 0],
                    'lock' => ['type' => 'boolean', 'description' => 'Keep these nations on the target when teams are built again.', 'default' => false],
                    'override_reason' => ['type' => 'string', 'description' => 'Note saved on the new assignments, 10 to 1000 characters.'],
                ],
                'response' => $envelope(['objective' => [...$objective, 'generation_version' => 7]], 'Alternative team selected.', 7),
                'errors' => [
                    '409' => $stale,
                    '422' => 'The objective is already approved or dispatched, the team has locked or reserved nations that must be removed first, or that alternative no longer exists. '.$held,
                    '503' => $off,
                ],
                'notes' => ['This raises `generation_version` for the whole operation. Other teams stay approvable.'],
            ],
            'api.milcom.objectives.assignments.manual' => [
                'summary' => 'Add a nation to a team by hand',
                'description' => 'Puts one friendly nation on the objective\'s team, with a reason. The nation is scored against the target and must pass the same game rules as a recommended one.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'friendly_nation_id' => ['type' => 'integer', 'required' => true, 'description' => 'Nation ID of the friendly nation to add.', 'example' => 512044],
                    'override_reason' => ['type' => 'string', 'required' => true, 'description' => 'Why this nation was picked by hand, 10 to 1000 characters.', 'example' => 'Officer selected this nation for a specific tactical role.'],
                    'lock' => ['type' => 'boolean', 'description' => 'Keep this nation on the target when teams are built again.', 'default' => false],
                ],
                'response_status' => 200,
                'response' => $envelope(
                    ['assignment' => array_diff_key($assignment, array_flip(['declared_war_id', 'approved_at', 'dispatched_at', 'engaged_at', 'completed_at', 'released_at']))],
                    'Nation added to the team.',
                    7,
                ),
                'errors' => [
                    '409' => 'The nation cannot attack this target (`blockers` says why), or the `generation_version` is stale.',
                    '422' => 'The objective is already approved, the nation does not exist, or it replaces a nation whose slot is reserved. '.$held,
                    '503' => $off,
                ],
                'notes' => [
                    'This raises `generation_version` for the whole operation. Other teams stay approvable.',
                    'A newly created assignment is returned without the timestamp columns that are still empty.',
                    'Assignment statuses: `proposed`, `approved`, `dispatched`, `engaged`, `completed`, `released`, `failed`.',
                ],
            ],
            'api.milcom.objectives.assignments.destroy' => [
                'summary' => 'Remove a nation from a team',
                'description' => 'Releases one assignment: the nation leaves the team and any attack slot reserved for it is freed. The row is kept with the status `released`.',
                'path' => [
                    ...$objectivePath,
                    'assignment' => ['type' => 'integer', 'description' => 'Assignment ID. Must belong to the objective.', 'example' => 904],
                ],
                'body' => [
                    'generation_version' => $generation,
                    'reason' => ['type' => 'string', 'required' => true, 'description' => 'Why the nation was removed, 10 to 1000 characters.', 'example' => 'Nation asked to be taken off this target.'],
                ],
                'response' => $envelope(
                    ['assignment' => [...$assignment, 'status' => 'released', 'override_reason' => 'Nation asked to be taken off this target.', 'released_at' => '2026-12-17T15:08:12.000000Z']],
                    'Nation removed from the team.',
                    8,
                ),
                'errors' => [
                    '404' => 'The assignment does not belong to this objective.',
                    '409' => $stale,
                    '422' => 'The Discord room for this target already exists, or the reason is missing or too short. '.$held,
                    '503' => $off,
                ],
                'notes' => [
                    'Send the fields as a JSON body on the DELETE request.',
                    'This raises `generation_version`, and teams built before the change are no longer current: start a new recommendation run before approving anything in this operation.',
                    'The objective moves to `review`, or to `blocked` when the team is now smaller than the minimum size.',
                ],
            ],
            'api.milcom.objectives.cancel' => [
                'summary' => 'Cancel a target',
                'description' => 'Drops the objective from the operation: its assignments are released and its status becomes `cancelled`. For a counter this also records that the attack was deliberately not countered.',
                'path' => $objectivePath,
                'body' => [
                    'generation_version' => $generation,
                    'reason' => ['type' => 'string', 'required' => true, 'description' => 'Why the target was cancelled, 10 to 1000 characters.', 'example' => 'Target left the enemy alliance.'],
                ],
                'response_status' => 200,
                'response' => $envelope(
                    ['objective' => [
                        ...$objective,
                        'status' => 'cancelled',
                        'metadata' => ['cancellation_reason' => 'Target left the enemy alliance.'],
                        'cancelled_at' => '2026-12-17T15:12:44.000000Z',
                    ]],
                    'Target cancelled.',
                ),
                'errors' => [
                    '409' => $stale,
                    '422' => 'A war has already started or finished for this target, or the reason is missing or too short. '.$held,
                    '503' => $off,
                ],
                'notes' => ['The returned objective can also carry its `operation`, loaded while cancelling.'],
            ],
            'api.milcom.objectives.dispatch.retry' => [
                'summary' => 'Retry a failed Discord room',
                'description' => 'Puts the failed Discord room of this objective back in the queue. It continues from where the failed attempt stopped, so a room that was already created is not created twice.',
                'path' => $objectivePath,
                'body' => ['generation_version' => $generation],
                'response_status' => 200,
                'response' => $envelope(['dispatch' => $dispatch], 'Discord room retry started.'),
                'errors' => [
                    '409' => $stale,
                    '422' => 'There is no failed Discord room to retry, the target is already finished, or the retry is no longer available. '.$held,
                    '503' => $off,
                ],
                'notes' => ['Read the objective to see whether a retry is possible: its `dispatch.can_retry` is true only for a failed room.'],
            ],
        ],
    ];
})();
