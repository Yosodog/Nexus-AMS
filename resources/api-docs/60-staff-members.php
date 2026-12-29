<?php

return (static function (): array {
    $exceptionExample = [
        'id' => 14,
        'nation_id' => 123456,
        'category' => 'vacation',
        'category_label' => 'Vacation',
        'status' => 'scheduled',
        'starts_at' => '2026-12-20T06:00:00+00:00',
        'ends_at' => '2027-01-03T06:00:00+00:00',
        'timezone' => 'America/Chicago',
        'member_reason' => 'Approved holiday leave. Inactivity messages are paused until you are back.',
        'private_notes' => 'Confirmed in a Discord ticket.',
        'affected_automations' => ['send_in_game_message', 'send_discord_notification'],
        'approved_at' => '2026-12-17T14:02:11+00:00',
        'approved_by' => ['id' => 7, 'name' => 'Grace'],
        'last_reviewed_at' => '2026-12-17T14:02:11+00:00',
        'last_reviewed_by' => ['id' => 7, 'name' => 'Grace'],
        'expired_at' => null,
        'revoked_at' => null,
        'revoked_by' => null,
        'revocation_reason' => null,
    ];

    $exceptionBody = [
        'category' => [
            'type' => 'string',
            'required' => true,
            'description' => 'Why the member is excused.',
            'enum' => ['vacation', 'military_leave', 'verified_outage', 'approved_exception'],
            'example' => 'vacation',
        ],
        'starts_at' => [
            'type' => 'string',
            'required' => true,
            'description' => 'Local start time in `timezone`, written as `YYYY-MM-DDTHH:MM` with no seconds and no offset.',
            'example' => '2026-12-20T00:00',
        ],
        'ends_at' => [
            'type' => 'string',
            'required' => true,
            'description' => 'Local end time in `timezone`, same format as `starts_at`. Must be after `starts_at` and in the future.',
            'example' => '2027-01-03T00:00',
        ],
        'timezone' => [
            'type' => 'string',
            'description' => 'IANA time zone that `starts_at` and `ends_at` are written in. Defaults to the site time zone.',
            'example' => 'America/Chicago',
        ],
        'member_reason' => [
            'type' => 'string',
            'required' => true,
            'description' => 'Explanation the member sees. Up to 2000 characters. Do not put confidential details here.',
            'example' => 'Approved holiday leave. Inactivity messages are paused until you are back.',
        ],
        'private_notes' => [
            'type' => 'string',
            'description' => 'Notes only staff who can manage exceptions see. Up to 10000 characters.',
            'example' => 'Confirmed in a Discord ticket.',
        ],
        'affected_automations' => [
            'type' => 'array',
            'required' => true,
            'description' => 'Which automatic actions to pause, at least one. Actions left out keep running. Values: `auto_enroll_direct_deposit`, `send_in_game_message`, `send_discord_notification`, `disable_account`.',
            'example' => ['send_in_game_message', 'send_discord_notification'],
        ],
    ];

    $exceptionPath = [
        'nation' => ['type' => 'integer', 'description' => 'Nation ID of the member.', 'example' => 123456],
        'memberInactivityException' => ['type' => 'integer', 'description' => 'Exception ID. It must belong to the nation in the path.', 'example' => 14],
    ];

    return [
        'key' => 'staff-members',
        'title' => 'Members',
        'audience' => 'staff',
        'order' => 60,
        'summary' => 'The alliance member roster, one member\'s page, and leave or inactivity exceptions.',
        'endpoints' => [
            'api.v1.staff.members.list' => [
                'summary' => 'List members',
                'description' => 'The roster from the admin members page: every nation in the alliance that is not an applicant and not in vacation mode, ordered by nation ID. Extra figures are added only when your role has the permission the admin page asks for.',
                'query' => [
                    'search' => ['type' => 'string', 'description' => 'Only members whose leader name contains this text. Not case sensitive.', 'example' => 'ada'],
                    'inactive' => ['type' => 'boolean', 'description' => '`1` for members with an open inactivity episode, `0` for the rest. Leave out for everyone.'],
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [
                        [
                            'nation_id' => 123456,
                            'leader_name' => 'Ada',
                            'nation_name' => 'Lovelace',
                            'score' => 3541.25,
                            'cities' => 21,
                            'timezone' => -5,
                            'is_inactive' => true,
                            'inactive_since_at' => '2026-12-10T08:00:00+00:00',
                            'last_active_at' => '2026-12-06T21:14:00+00:00',
                            'inactivity' => [
                                'episode_started_at' => '2026-12-10T08:00:00+00:00',
                                'last_notified_at' => '2026-12-12T08:00:00+00:00',
                                'direct_deposit_auto_enrolled_at' => null,
                                'direct_deposit_opted_out_at' => null,
                            ],
                            'spies' => 60,
                            'military' => [
                                'soldiers' => ['units' => 315000, 'percent_of_max' => 100],
                                'tanks' => ['units' => 13125, 'percent_of_max' => 50],
                                'aircraft' => ['units' => 1575, 'percent_of_max' => 100],
                                'ships' => ['units' => 0, 'percent_of_max' => 0],
                            ],
                            'resources' => [
                                'money' => ['total' => 18250000.5, 'in_nation' => 2250000.5],
                                'steel' => ['total' => 41000, 'in_nation' => 6000],
                                'gasoline' => ['total' => 38000, 'in_nation' => 5000],
                                'aluminum' => ['total' => 27000, 'in_nation' => 4000],
                                'munitions' => ['total' => 39000, 'in_nation' => 5500],
                                'uranium' => ['total' => 3200, 'in_nation' => 1200],
                                'food' => ['total' => 150000, 'in_nation' => 90000],
                            ],
                            'profitability' => [
                                'rank' => 4,
                                'net_per_day' => 9120450.75,
                                'money_per_day' => 6200100.25,
                                'city_income_per_day' => 11450000,
                                'power_cost_per_day' => -310000,
                                'food_cost_per_day' => -525000,
                                'military_upkeep_per_day' => -2100000,
                            ],
                        ],
                    ],
                    'links' => ['first' => '…/admin/members?page=1', 'last' => '…/admin/members?page=3', 'prev' => null, 'next' => '…/admin/members?page=2'],
                    'meta' => [
                        'current_page' => 1,
                        'per_page' => 25,
                        'total' => 58,
                        'last_page' => 3,
                        'summary' => ['total_members' => 58, 'total_cities' => 1104, 'average_score' => 3120.44, 'inactive_members' => 3],
                    ],
                ],
                'errors' => [
                    '422' => '`inactive` is not a boolean, or `search` is longer than 100 characters.',
                ],
                'notes' => [
                    '`spies` and `military` are only present if your role has `view-mmr` or `view-wars`.',
                    '`resources` is only present with `view-accounts`. `total` is what the nation holds in-game plus all of its alliance bank accounts; `in_nation` is the in-game part.',
                    '`profitability` is only present with `view-financial-reports`, and is `null` for a member without a current profitability snapshot.',
                    '`meta.summary` always describes the whole roster, not just the rows that matched your filters.',
                    '`timezone` is the nation\'s update offset from UTC in hours.',
                ],
            ],
            'api.v1.staff.members.show' => [
                'summary' => 'Get one member',
                'description' => 'The admin member page for one nation as data: current score and cities, a year of score history, a timeline of recent activity, and the finance sections your role is allowed to see. It works for any synced nation, not only current members.',
                'path' => [
                    'nation' => ['type' => 'integer', 'description' => 'Nation ID.', 'example' => 123456],
                ],
                'query' => [
                    'timeline_categories[]' => [
                        'type' => 'array',
                        'description' => 'Limit the timeline to these categories. Repeat the parameter for several. Categories you cannot access are ignored.',
                        'enum' => ['membership', 'applications', 'finance', 'audits', 'military', 'communications'],
                    ],
                    'timeline_filter' => ['type' => 'boolean', 'description' => 'Send `1` with no `timeline_categories[]` to get an empty timeline. Without either parameter every category you can access is included.'],
                ],
                'response' => [
                    'data' => [
                        'nation' => [
                            'id' => 123456,
                            'leader_name' => 'Ada',
                            'nation_name' => 'Lovelace',
                            'alliance_id' => 877,
                            'alliance_position' => 'MEMBER',
                            'last_synced_at' => '2026-12-17T13:00:04+00:00',
                        ],
                        'score' => 3541.25,
                        'cities' => 21,
                        'score_history' => [
                            ['date' => '2026-12-16', 'score' => 3538.5],
                            ['date' => '2026-12-17', 'score' => 3541.25],
                        ],
                        'taxes' => [
                            'last_30_days' => [
                                'total_money' => 48250000,
                                'window_starts_at' => '2026-11-17T14:00:00+00:00',
                                'window_ends_at' => '2026-12-17T14:00:00+00:00',
                                'latest_recorded_at' => '2026-12-17T12:00:00+00:00',
                            ],
                            'daily_history' => [
                                ['date' => '2026-12-17', 'money' => 1650000, 'steel' => 120, 'gasoline' => 90, 'aluminum' => 80, 'munitions' => 95, 'uranium' => 4, 'food' => 2100],
                            ],
                            'last_7_days' => [
                                ['date' => '2026-12-17', 'money' => 1650000, 'steel' => 120, 'munitions' => 95, 'food' => 2100],
                            ],
                        ],
                        'resource_history' => [
                            ['date' => '2026-12-17', 'money' => 2250000.5, 'steel' => 6000, 'aluminum' => 4000, 'gasoline' => 5000, 'munitions' => 5500],
                        ],
                        'recent_loans' => [
                            ['id' => 31, 'amount' => 25000000, 'status' => 'approved', 'status_label' => 'Approved', 'requested_at' => '2026-11-02T19:20:00+00:00'],
                        ],
                        'recent_grants' => [
                            [
                                'id' => 88,
                                'grant_id' => 5,
                                'program_name' => 'Project grant',
                                'program_version' => 3,
                                'status' => 'denied',
                                'decision_reason' => 'eligibility_not_met',
                                'decision_reason_label' => 'Eligibility requirements not met',
                                'decision_explanation' => 'You already hold this project.',
                                'internal_note' => 'Second request this month.',
                                'submitted_at' => '2026-12-01T10:00:00+00:00',
                                'decided_at' => '2026-12-01T16:30:00+00:00',
                                'disbursed_at' => null,
                            ],
                        ],
                        'recent_city_grants' => [
                            ['id' => 54, 'city_number' => 21, 'status' => 'approved', 'requested_at' => '2026-10-12T09:00:00+00:00'],
                        ],
                        'accounts' => [
                            [
                                'id' => 12,
                                'name' => 'Main',
                                'frozen' => false,
                                'resources' => ['money' => 16000000, 'coal' => 0, 'oil' => 0, 'uranium' => 2000, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 33000, 'munitions' => 33500, 'steel' => 35000, 'aluminum' => 23000, 'food' => 60000],
                                'updated_at' => '2026-12-17T12:00:09+00:00',
                            ],
                        ],
                        'inactivity_exceptions' => [$exceptionExample],
                        'timeline' => [
                            'items' => [
                                [
                                    'key' => 'application:19:decision:APPROVED',
                                    'category' => 'applications',
                                    'occurred_at' => '2026-01-04T18:22:10+00:00',
                                    'actor_kind' => 'staff',
                                    'actor' => 'Application review team',
                                    'summary' => 'Membership application Approved.',
                                    'status' => 'Approved',
                                    'record' => 'application #19',
                                ],
                            ],
                            'available_categories' => ['membership', 'applications', 'finance'],
                            'selected_categories' => ['membership', 'applications', 'finance'],
                            'unavailable_categories' => [],
                            'is_truncated' => false,
                            'limit' => 30,
                        ],
                    ],
                ],
                'errors' => [
                    '404' => 'No synced nation has this ID.',
                    '422' => 'A `timeline_categories[]` value is not a known category.',
                ],
                'notes' => [
                    'Sections are left out entirely when your role lacks the permission: `taxes` needs `view-taxes`, `resource_history` needs `view-mmr`, `recent_loans` needs `view-loans`, `recent_grants` needs `view-grants`, `recent_city_grants` needs `view-city-grants`, `accounts` needs `view-accounts`, and `inactivity_exceptions` needs `manage-member-exceptions`.',
                    '`internal_note` inside `recent_grants` is only present with `manage-grants`.',
                    'The timeline shows at most 30 entries, newest first. `available_categories` lists the categories your role can see; `unavailable_categories` lists any that could not be loaded right now.',
                    'Tax windows are always UTC. `actor_kind` is `system`, `staff` or `member`.',
                ],
            ],
            'api.v1.staff.members.inactivity-exceptions.store' => [
                'summary' => 'Approve an inactivity exception',
                'description' => 'Records a leave or inactivity exception for a member, pausing the automatic inactivity actions you choose for a fixed window. The token owner is recorded as the approver.',
                'path' => [
                    'nation' => ['type' => 'integer', 'description' => 'Nation ID of the member.', 'example' => 123456],
                ],
                'body' => $exceptionBody,
                'response' => ['data' => $exceptionExample],
                'errors' => [
                    '403' => 'Your role needs both `view-members` and `manage-member-exceptions`.',
                    '404' => 'No synced nation has this ID.',
                    '422' => 'A field is missing or badly formatted, the window ends in the past, or it overlaps another exception for the same member (reported on `starts_at`).',
                ],
                'notes' => [
                    'Both `view-members` and `manage-member-exceptions` are required, not just one of them.',
                    'Times are sent as local wall-clock times in `timezone` and returned as ISO-8601 instants.',
                    'Back-to-back exceptions are allowed; overlapping ones are not.',
                    '`status` is `scheduled`, `active`, `expired` or `revoked`.',
                ],
            ],
            'api.v1.staff.members.inactivity-exceptions.update' => [
                'summary' => 'Review or extend an inactivity exception',
                'description' => 'Replaces an exception\'s details and records the token owner as the latest reviewer. Send every field, as on create.',
                'path' => $exceptionPath,
                'body' => $exceptionBody,
                'response' => ['data' => [...$exceptionExample, 'ends_at' => '2027-01-10T06:00:00+00:00']],
                'errors' => [
                    '403' => 'Your role needs both `view-members` and `manage-member-exceptions`.',
                    '404' => 'The exception does not exist or belongs to a different nation.',
                    '422' => 'Validation failed, the exception is already expired or revoked, the new window overlaps another exception, or you tried to change something that is locked once the exception has started.',
                ],
                'notes' => [
                    'Once an exception has started you can extend its end time, but its start time, category and time zone can no longer change.',
                    'Expired and revoked exceptions cannot be edited. Create a new one instead.',
                ],
            ],
            'api.v1.staff.members.inactivity-exceptions.destroy' => [
                'summary' => 'End an inactivity exception early',
                'description' => 'Revokes an exception. The record is kept with the reason and who revoked it; nothing is deleted.',
                'path' => $exceptionPath,
                'body' => [
                    'revocation_reason' => ['type' => 'string', 'required' => true, 'description' => 'Why the exception is ending early. Up to 2000 characters.', 'example' => 'Member returned early.'],
                ],
                'response' => ['data' => [
                    ...$exceptionExample,
                    'status' => 'revoked',
                    'revoked_at' => '2026-12-22T09:15:00+00:00',
                    'revoked_by' => ['id' => 7, 'name' => 'Grace'],
                    'revocation_reason' => 'Member returned early.',
                ]],
                'errors' => [
                    '403' => 'Your role needs both `view-members` and `manage-member-exceptions`.',
                    '404' => 'The exception does not exist or belongs to a different nation.',
                    '422' => '`revocation_reason` is missing, or the exception has already expired.',
                ],
                'notes' => [
                    'The reason is sent in the JSON body of the DELETE request.',
                    'Revoking an exception that is already revoked returns it unchanged.',
                ],
            ],
            'api.v1.staff.members.index' => [
                'summary' => 'List members (older format)',
                'description' => 'The original member list, kept so existing tools keep working. It returns every nation in the alliance in one unpaginated response, each with its raw synced nation record and Discord link. Sections your role may not see are `null`. New tools should use `GET /admin/members`, which is paginated and filterable.',
                'response' => [
                    'members' => [
                        [
                            'nation' => [
                                'id' => 123456,
                                'alliance_id' => 877,
                                'alliance_position' => 'MEMBER',
                                'nation_name' => 'Lovelace',
                                'leader_name' => 'Ada',
                                'score' => 3541.25,
                                'num_cities' => 21,
                                'discord' => 'ada',
                                'discord_id' => '314159265358979323',
                                'resources' => ['nation_id' => 123456, 'money' => 2250000.5, 'steel' => 6000, 'food' => 90000],
                                'military' => ['nation_id' => 123456, 'soldiers' => 315000, 'tanks' => 13125, 'aircraft' => 1575, 'ships' => 0, 'spies' => 60],
                            ],
                            'discord' => [
                                'nation_handle' => 'ada',
                                'nation_discord_id' => '314159265358979323',
                                'account' => ['discord_id' => '314159265358979323', 'discord_username' => 'ada', 'linked_at' => '2026-01-04T18:25:00.000000Z'],
                            ],
                        ],
                    ],
                ],
                'response_status' => 200,
                'notes' => [
                    'The response is not wrapped in `data` and is not paginated.',
                    '`nation` is the full synced nation record, so it has many more columns than shown here. Unlike the newer endpoint it also lists applicants and nations in vacation mode.',
                    '`nation.resources` is `null` unless your role has `view-accounts`. `nation.military` is `null` unless it has `view-mmr` or `view-wars`.',
                    '`discord.account` is the member\'s linked Discord account on this site, or `null` if they have not linked one. It is also `null`, as are `nation.discord_id` and `discord.nation_discord_id`, unless your role has `edit-users` and may manage that member.',
                ],
            ],
        ],
    ];
})();
