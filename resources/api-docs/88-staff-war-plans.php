<?php

return (static function (): array {
    $nation = static fn (int $id, string $leaderName, string $nationName, array $alliance): array => [
        'id' => $id,
        'alliance_id' => $alliance['id'],
        'leader_name' => $leaderName,
        'nation_name' => $nationName,
        'score' => 3120.5,
        'num_cities' => 19,
        'color' => 'blue',
        'vacation_mode_turns' => 0,
        'beige_turns' => 0,
        'offensive_wars_count' => 1,
        'defensive_wars_count' => 0,
        'alliance' => $alliance,
        'military' => ['soldiers' => 100000, 'tanks' => 5000, 'aircraft' => 1200, 'ships' => 40, 'missiles' => 2, 'nukes' => 1],
    ];

    $friendly = $nation(512044, 'Ada', 'Lovelace', ['id' => 877, 'name' => 'Rose Guard', 'acronym' => 'RG']);
    $enemy = $nation(612398, 'Marcus Vale', 'Ironhold', ['id' => 1290, 'name' => 'Iron Pact', 'acronym' => 'IP']);
    $lastActive = ['account_profile' => ['last_active' => '2026-12-17T12:00:00+00:00']];

    $target = [
        'id' => 55,
        'war_plan_id' => 3,
        'nation_id' => 612398,
        'target_priority_score' => 75,
        'preferred_war_type' => 'ordinary',
        'meta' => null,
        'computed_at' => null,
        'assignments_count' => 1,
    ];

    $planPath = ['plan' => ['type' => 'integer', 'description' => 'War plan ID.', 'example' => 3]];
    $gone = 'The previous war room is retired on this site (`error.code` is `legacy_milcom_gone`). Use the military operations endpoints instead.';
    $permission = 'The token owner needs the `manage-war-room` permission, otherwise the answer is 403.';
    $bare = 'The answer is not wrapped in `data`.';

    return [
        'key' => 'staff-war-plans',
        'title' => 'War plans (previous war room)',
        'audience' => 'staff',
        'order' => 88,
        'summary' => 'Read-only data from the previous war room, which military operations replaced. A war plan there is a list of enemy targets with friendly nations assigned to each. These endpoints only answer on sites that still run the previous war room; everywhere else they answer 410 and you should use the military operations endpoints. New tools should not build on them.',
        'endpoints' => [
            'api.admin.war-plans.targets' => [
                'summary' => 'List a war plan\'s targets',
                'description' => 'Returns the enemy nations in the plan, highest priority first, with their military and how many friendly nations are assigned to each.',
                'path' => $planPath,
                'response' => [
                    'targets' => [[...$target, 'nation' => [...$enemy, ...$lastActive]]],
                    'preferred_assignments_per_target' => 3,
                ],
                'errors' => ['404' => 'No war plan has this ID.', '410' => $gone],
                'notes' => [$permission, $bare, '`preferred_assignments_per_target` is the team size the plan aims for, given how many friendly nations are available.'],
            ],
            'api.admin.war-plans.target-candidates' => [
                'summary' => 'List candidates for a target',
                'description' => 'Returns the friendly nations that could attack one target and are not assigned to it yet, each with a match score.',
                'path' => [
                    ...$planPath,
                    'target' => ['type' => 'integer', 'description' => 'War plan target ID. Must belong to the plan.', 'example' => 55],
                ],
                'response' => [
                    'target_id' => 55,
                    'candidates' => [[
                        'friendly' => $friendly,
                        'score' => 59.59,
                        'recommended' => true,
                        'assignment_load' => 0,
                        'max_assignments' => 3,
                        'available_slots' => 3,
                    ]],
                ],
                'errors' => ['404' => 'No war plan has this ID, or the target belongs to another plan.', '410' => $gone],
                'notes' => [$permission, $bare, '`recommended` is false when the nation has no free attack slot or is too weak against the target.'],
            ],
            'api.admin.war-plans.assignments' => [
                'summary' => 'List a war plan\'s assignments',
                'description' => 'Returns who is assigned to which target, best match first, with both nations and the squad the assignment belongs to.',
                'path' => $planPath,
                'response' => [
                    'assignments' => [[
                        'id' => 310,
                        'war_plan_id' => 3,
                        'war_plan_target_id' => 55,
                        'friendly_nation_id' => 512044,
                        'war_plan_squad_id' => null,
                        'match_score' => 80,
                        'status' => 'proposed',
                        'is_overridden' => false,
                        'is_locked' => false,
                        'meta' => null,
                        'created_at' => '2026-07-30T09:12:00+00:00',
                        'updated_at' => '2026-07-30T09:12:00+00:00',
                        'friendly_nation' => $friendly,
                        'target' => [...$target, 'assignments_count' => null, 'nation' => $enemy],
                        'squad' => null,
                    ]],
                ],
                'errors' => ['404' => 'No war plan has this ID.', '410' => $gone],
                'notes' => [$permission, $bare],
            ],
            'api.admin.war-plans.friendlies' => [
                'summary' => 'List a war plan\'s friendly nations',
                'description' => 'Returns every friendly nation available to the plan, how loaded each one is, and which of them have no assignment yet.',
                'path' => $planPath,
                'response' => [
                    'friendlies' => [[...$friendly, ...$lastActive]],
                    'friendly_stats' => [[
                        'friendly_nation_id' => 512044,
                        'assignment_load' => 1,
                        'available_slots' => 3,
                        'remaining_slots' => 2,
                        'max_assignments' => 3,
                        'offensive_wars' => 1,
                        'defensive_wars' => 0,
                        'remaining_offensive_capacity' => 2,
                    ]],
                    'unassigned' => [],
                ],
                'errors' => ['404' => 'No war plan has this ID.', '410' => $gone],
                'notes' => [$permission, $bare, '`unassigned` uses the same nation shape as `friendlies`.'],
            ],
        ],
    ];
})();
