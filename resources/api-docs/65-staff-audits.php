<?php

$definition = [
    'schema_version' => 1,
    'criteria' => [
        'group' => 'all',
        'rules' => [[
            'id' => '511f1001-2106-4542-aa4d-67ee37df35e1',
            'field' => 'nation.score',
            'operator' => 'gt',
            'value' => 1000,
        ]],
    ],
    'exceptions' => ['group' => 'any', 'rules' => []],
];

$rule = [
    'id' => 14,
    'name' => 'Score ceiling',
    'target_type' => 'nation',
    'priority' => 'high',
    'enabled' => true,
    'revision' => 3,
    'plain_language_summary' => 'Alert when all of: Score is greater than 1,000 score.',
    'violations_count' => 2,
    'last_evaluation' => [
        'status' => 'success',
        'label' => 'Healthy',
        'error' => null,
        'evaluated_at' => '2026-12-17T06:00:03+00:00',
    ],
];

$managedRule = [
    ...$rule,
    'description' => 'Review nations over the score threshold.',
    'remediation_guidance' => 'Reduce score or ask staff for a waiver.',
    'admin_notes' => 'Agreed at the December government meeting.',
    'definition' => $definition,
    'definition_fingerprint' => '9c1f6d0c5c0f4a0d8a1f0e7b6a5d4c3b2a1908f7e6d5c4b3a2918070605040ff',
];

$finding = [
    'id' => 812,
    'audit_rule_id' => 14,
    'rule_revision' => 3,
    'target_type' => 'nation',
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
    'city_id' => null,
    'city' => null,
    'summary' => 'Alert when score is greater than 1,000 score.',
    'evidence' => [[
        'scope' => 'criteria',
        'condition' => 'Score is greater than 1,000 score',
        'observed_display' => '2,400 score',
        'expected_display' => '1,000 score',
        'matched' => true,
    ]],
    'acknowledged_at' => null,
    'snoozed' => false,
    'waived_until' => null,
    'waived' => false,
    'due_at' => '2026-12-21T00:00:00+00:00',
    'overdue' => false,
    'remediation_note' => null,
    'last_evaluated_at' => '2026-12-17T06:00:03+00:00',
];

$ruleBody = [
    'name' => ['type' => 'string', 'required' => true, 'description' => 'Rule name, at most 255 characters.', 'example' => 'Score ceiling'],
    'target_type' => ['type' => 'string', 'required' => true, 'description' => 'What the rule checks: every member nation, or every member city.', 'enum' => ['nation', 'city'], 'example' => 'nation'],
    'priority' => ['type' => 'string', 'required' => true, 'description' => 'How urgent a match is.', 'enum' => ['high', 'medium', 'low', 'info'], 'example' => 'high'],
    'definition' => ['type' => 'object', 'required' => true, 'description' => 'The rule definition: `criteria` (alert when these match) and `exceptions` (unless these match). See the notes for the format.', 'example' => $definition],
    'enabled' => ['type' => 'boolean', 'required' => true, 'description' => 'Whether the rule is evaluated. Turning a rule on, or changing what an enabled rule checks, needs `impact_confirmation_token`.', 'example' => false],
    'description' => ['type' => 'string', 'description' => 'What the rule is for, shown to members. At most 5,000 characters.', 'example' => 'Review nations over the score threshold.'],
    'remediation_guidance' => ['type' => 'string', 'description' => 'What a member should do about a match, shown to members. At most 5,000 characters.', 'example' => 'Reduce score or ask staff for a waiver.'],
    'admin_notes' => ['type' => 'string', 'description' => 'Staff-only notes. At most 5,000 characters.'],
    'impact_confirmation_token' => ['type' => 'string', 'description' => 'The `confirmation_token` from a preview of exactly this `target_type` and `definition`, made by the same user within the last 10 minutes.'],
];

$ruleNotes = [
    'A `definition` has `schema_version` (1), `criteria` and `exceptions`. Each of those is a group: `{"group": "all" | "any", "rules": [...]}`. A rule is `{"id": "<uuid>", "field": "nation.score", "operator": "gt", "value": 1000}`, or a nested group. The server validates field names, operators and value types and answers 422 with the exact problem.',
    'An enabled rule needs at least one condition in `criteria`.',
    'Enabling a rule (or changing the conditions or target of a rule that is already enabled) requires a fresh preview: call `POST /admin/audits/rules/preview` with the same `target_type` and `definition`, check `match_count`, then send its `confirmation_token` as `impact_confirmation_token`. Saving a disabled rule, or renaming an enabled one, needs no token.',
    'Changing what an enabled rule checks starts a new revision: its current findings are closed and the rule is evaluated again in the background (`last_evaluation.status` is `pending` until that finishes).',
];

$notFoundRule = 'No audit rule has that ID.';
$buildInputsUnavailable = 'Market prices or radiation data needed for the calculation are missing right now. Nothing was queued; existing recommendations stay in place. Try again later.';

return [
    'key' => 'staff-audits',
    'title' => 'Audits',
    'audience' => 'staff',
    'order' => 65,
    'summary' => 'Audit rules, the nations and cities that currently break them, remediation follow-up, and the member city build audit.',
    'endpoints' => [
        'api.v1.staff.audits.index' => [
            'summary' => 'Get the audit overview',
            'description' => 'Headline counts, every audit rule (highest priority first) and up to 8 findings that need attention first: findings of high-priority rules and findings that are past their due date.',
            'response' => [
                'data' => [
                    'summary' => [
                        'total_rules' => 6,
                        'enabled_rules' => 5,
                        'unhealthy_rules' => 0,
                        'violations_total' => 9,
                        'violations_by_priority' => ['high' => 2, 'medium' => 7],
                        'violations_by_target' => ['nation' => 6, 'city' => 3],
                        'overdue_findings' => 1,
                    ],
                    'rules' => [$rule],
                    'attention_findings' => [[
                        ...$finding,
                        'rule' => ['id' => 14, 'name' => 'Score ceiling', 'priority' => 'high', 'target_type' => 'nation'],
                    ]],
                ],
            ],
            'notes' => [
                'Only current findings are counted: findings of enabled rules at their latest revision.',
                '`violations_by_priority` and `violations_by_target` only contain keys that have at least one finding.',
                '`unhealthy_rules` counts rules whose last evaluation ended in `warning`, `failed` or `migration_failed`.',
                'Rules in this response carry the same fields as in the rule list.',
            ],
        ],
        'api.v1.staff.audit-rules.index' => [
            'summary' => 'List audit rules',
            'description' => 'Audit rules with their current number of violations, ordered by priority (high, medium, low, info) and then by name.',
            'query' => [
                'target' => ['type' => 'string', 'description' => 'Only rules that check this kind of target.', 'enum' => ['nation', 'city']],
                'priority' => ['type' => 'string', 'description' => 'Only rules with this priority.', 'enum' => ['high', 'medium', 'low', 'info']],
                'status' => ['type' => 'string', 'description' => 'Only rules whose last evaluation ended in this status.', 'enum' => ['never_run', 'pending', 'success', 'warning', 'failed', 'migration_failed']],
                'enabled' => ['type' => 'string', 'description' => '`1` for enabled rules only, `0` for disabled rules only.', 'enum' => ['0', '1']],
                'search' => ['type' => 'string', 'description' => 'Text to find in the rule name or description.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$rule],
                'links' => ['first' => '…/admin/audits/rules?page=1', 'last' => '…/admin/audits/rules?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
            ],
            'errors' => ['422' => 'A filter has a value that is not in its list.'],
            'notes' => [
                '`plain_language_summary` is the rule\'s conditions in words. It reads "Needs rebuild in the guided editor." for an old rule whose definition could not be migrated.',
                'Callers who also hold `manage-audits` additionally get `description`, `remediation_guidance`, `admin_notes`, `definition` and `definition_fingerprint` on every rule, as shown under "Get one audit rule".',
            ],
        ],
        'api.v1.staff.audit-rules.show' => [
            'summary' => 'Get one audit rule',
            'description' => 'One audit rule. The fields needed to edit it are only included for callers who hold `manage-audits`.',
            'path' => ['auditRule' => ['type' => 'integer', 'description' => 'Audit rule ID.', 'example' => 14]],
            'response' => ['data' => $managedRule],
            'errors' => ['404' => $notFoundRule],
            'notes' => [
                'With `view-audits` only, the response stops after `last_evaluation`: `description`, `remediation_guidance`, `admin_notes`, `definition` and `definition_fingerprint` are left out.',
                '`definition` is `null` for an old rule whose definition could not be migrated; such a rule has to be rebuilt with an update.',
            ],
        ],
        'api.v1.staff.audit-rules.violations' => [
            'summary' => 'List a rule\'s violations',
            'description' => 'The nations or cities that currently match the rule, most recently checked first, with the evidence and the remediation state of each finding.',
            'path' => ['auditRule' => ['type' => 'integer', 'description' => 'Audit rule ID.', 'example' => 14]],
            'query' => [
                'acknowledgement' => ['type' => 'string', 'description' => 'Only findings the member has or has not acknowledged.', 'enum' => ['acknowledged', 'unacknowledged']],
                'waiver' => ['type' => 'string', 'description' => '`active` for findings with a waiver that has not run out, `none` for the rest.', 'enum' => ['active', 'none']],
                'due' => ['type' => 'string', 'description' => '`overdue` for a due date in the past, `upcoming` for one in the future, `none` for findings without a due date.', 'enum' => ['overdue', 'upcoming', 'none']],
                'target' => ['type' => 'string', 'description' => 'Text to find in the nation name, leader name or city name.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$finding],
                'links' => ['first' => '…/admin/audits/rules/14/violations?page=1', 'last' => '…/admin/audits/rules/14/violations?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
            ],
            'errors' => ['404' => $notFoundRule, '422' => 'A filter has a value that is not in its list.'],
            'notes' => [
                'A disabled rule has no current findings, so its list is empty.',
                '`city` and `city_id` are set when `target_type` is `city`; `nation` is the city\'s owner.',
                '`evidence` lists every condition that was checked (staff see all of them, including ones hidden from members). `scope` is `criteria` or `exceptions`. It can be empty for a finding that has not been re-evaluated since evidence was introduced; use `summary` then.',
                '`snoozed` means the member paused reminders; `waived` means staff have excused the finding until `waived_until`. Neither removes the finding from the list.',
            ],
        ],
        'api.v1.staff.audit-rules.preview' => [
            'summary' => 'Preview an audit rule',
            'description' => 'Runs a rule definition against the current member nations or cities without saving anything. Returns how many match, up to 20 sample matches with their evidence, and the confirmation token needed to enable a rule with exactly this definition.',
            'body' => [
                'target_type' => $ruleBody['target_type'],
                'definition' => $ruleBody['definition'],
            ],
            'response_status' => 200,
            'response' => [
                'data' => [
                    'definition' => $definition,
                    'plain_language_summary' => 'Alert when all of: Score is greater than 1,000 score.',
                    'match_count' => 1,
                    'sample_limit' => 20,
                    'samples' => [[
                        'id' => 123456,
                        'label' => 'Lovelace',
                        'secondary_label' => 'Ada',
                        'target_key' => 'nation:123456',
                        'evidence' => [[
                            'condition_id' => '511f1001-2106-4542-aa4d-67ee37df35e1',
                            'scope' => 'criteria',
                            'field' => 'nation.score',
                            'field_label' => 'Score',
                            'condition' => 'Score is greater than 1,000 score',
                            'operator' => 'gt',
                            'operator_label' => 'is greater than',
                            'observed' => 2400,
                            'observed_display' => '2,400 score',
                            'expected' => 1000,
                            'expected_display' => '1,000 score',
                            'matched' => true,
                            'member_safe' => true,
                        ]],
                        'warnings' => [],
                    ]],
                    'warnings' => [],
                    'evaluation_time_ms' => 42,
                    'definition_fingerprint' => '9c1f6d0c5c0f4a0d8a1f0e7b6a5d4c3b2a1908f7e6d5c4b3a2918070605040ff',
                    'confirmation_token' => 'eyJpdiI6IkZ…',
                ],
            ],
            'errors' => [
                '422' => 'The definition is not valid (the `errors.definition` list says why), or evaluating it failed for some nations or cities (`code` is `audit_preview_failed`); such a rule cannot be enabled until the preview succeeds.',
            ],
            'notes' => [
                '`definition` in the response is the normalized form the server would store.',
                '`confirmation_token` is valid for 10 minutes, only for the user who made the preview, and only for this exact `target_type` and `definition`.',
                'For a city rule, a sample\'s `label` is the city name and `secondary_label` the owning nation.',
                'The preview evaluates every member nation or city, so it can take a few seconds on a large alliance.',
            ],
        ],
        'api.v1.staff.audit-rules.store' => [
            'summary' => 'Create an audit rule',
            'description' => 'Creates an audit rule. A rule created enabled is evaluated in the background straight away.',
            'body' => $ruleBody,
            'response' => ['data' => [...$managedRule, 'id' => 15, 'enabled' => false, 'revision' => 1, 'violations_count' => 0, 'last_evaluation' => ['status' => 'never_run', 'label' => 'Never run', 'error' => null, 'evaluated_at' => null]]],
            'errors' => [
                '422' => 'A field is missing or invalid, the definition is not valid, an enabled rule has no conditions, or `impact_confirmation_token` is missing, expired, from another user or from a different definition ("Test the current rule and confirm its impact before activating it.").',
            ],
            'notes' => $ruleNotes,
        ],
        'api.v1.staff.audit-rules.update' => [
            'summary' => 'Update an audit rule',
            'description' => 'Replaces the rule. Send every field, not only the ones that change: a field left out is cleared.',
            'path' => ['auditRule' => ['type' => 'integer', 'description' => 'Audit rule ID.', 'example' => 14]],
            'body' => $ruleBody,
            'response' => ['data' => $managedRule],
            'errors' => [
                '404' => $notFoundRule,
                '422' => 'The same refusals as creating a rule.',
            ],
            'notes' => [
                ...$ruleNotes,
                'Setting `enabled` to `false` closes the rule\'s current findings.',
            ],
        ],
        'api.v1.staff.audit-rules.destroy' => [
            'summary' => 'Disable an audit rule',
            'description' => 'Disables the rule and closes its current findings. The rule itself is kept, exactly like the "disable" action on the website: nothing is deleted, and it can be enabled again with an update.',
            'path' => ['auditRule' => ['type' => 'integer', 'description' => 'Audit rule ID.', 'example' => 14]],
            'response' => ['data' => [...$managedRule, 'enabled' => false, 'violations_count' => 0, 'last_evaluation' => ['status' => 'never_run', 'label' => 'Never run', 'error' => null, 'evaluated_at' => '2026-12-17T06:00:03+00:00']]],
            'errors' => ['404' => $notFoundRule],
            'notes' => ['Calling this on a rule that is already disabled is harmless and still answers 200.'],
        ],
        'api.v1.staff.audits.run' => [
            'summary' => 'Run all audits now',
            'description' => 'Queues an evaluation of every enabled audit rule. The call returns immediately; findings refresh once the background run finishes.',
            'response_status' => 202,
            'response' => ['data' => ['queued' => true, 'message' => 'Audit run queued. Violations will refresh after processing.']],
            'notes' => ['Audits also run on their own schedule. Poll `last_evaluation.evaluated_at` on the rules to see when the run you queued has finished.'],
        ],
        'api.v1.staff.audits.notify' => [
            'summary' => 'Send audit reminders',
            'description' => 'Kept for parity with the website button. Audit reminders are delivered automatically with the daily digest, so this endpoint sends nothing and only says so.',
            'response_status' => 200,
            'response' => ['data' => ['sent' => false, 'message' => 'Audit reminders are delivered automatically in the daily digest.']],
            'notes' => ['`sent` is always `false`.'],
        ],
        'api.v1.staff.audits.results.remediation' => [
            'summary' => 'Update a finding\'s remediation',
            'description' => 'Sets the due date, the waiver and the staff note of one finding. All three are replaced together: a field you leave out is cleared.',
            'path' => ['auditResult' => ['type' => 'integer', 'description' => 'The finding `id` from a violations list.', 'example' => 812]],
            'body' => [
                'due_at' => ['type' => 'string', 'description' => 'When the member should have fixed it (any date format, ISO-8601 recommended). Leave out or send `null` for no due date.', 'example' => '2026-12-21T00:00:00+00:00'],
                'waived_until' => ['type' => 'string', 'description' => 'Excuse the finding until this moment. Must be in the future. Leave out or send `null` for no waiver.', 'example' => '2027-01-04T00:00:00+00:00'],
                'remediation_note' => ['type' => 'string', 'description' => 'Staff follow-up note, at most 500 characters. HTML is stripped.', 'example' => 'Agreed two weeks to rebuild after the war.'],
                'clear_waiver' => ['type' => 'boolean', 'description' => 'Send `true` to remove the waiver even when `waived_until` is also sent.'],
            ],
            'response' => ['data' => [
                ...$finding,
                'rule' => ['id' => 14, 'name' => 'Score ceiling', 'priority' => 'high', 'target_type' => 'nation'],
                'waived_until' => '2027-01-04T00:00:00+00:00',
                'waived' => true,
                'remediation_note' => 'Agreed two weeks to rebuild after the war.',
            ]],
            'errors' => [
                '404' => 'No finding has that ID. Findings disappear when a later audit run no longer matches, or when their rule changes.',
                '422' => '`waived_until` is not in the future, a date cannot be read, or the note is longer than 500 characters.',
            ],
            'notes' => [
                'To change only one of the three values, read the finding first and send the other two back unchanged.',
                'Each update is recorded in the finding\'s history, which the member can see.',
            ],
        ],
        'api.v1.staff.audits.city-builds.index' => [
            'summary' => 'List member city build audits',
            'description' => 'Every eligible member nation, by nation name, with a comparison of its cities against the city build the site currently recommends for it. A city matches only when its improvements equal the recommendation, it is powered, and it has at least the target infrastructure and land.',
            'query' => [
                'search' => ['type' => 'string', 'description' => 'Text to find in the nation or leader name. A whole number also matches that nation ID.'],
                'per_page' => ['type' => 'integer', 'description' => 'Members per page, at most 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [[
                    'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada', 'num_cities' => 21],
                    'status' => 'needs_changes',
                    'recommendation_status' => 'ready',
                    'city_count' => 21,
                    'matching_city_count' => 20,
                    'cities_needing_changes' => 1,
                    'total_changes' => 3,
                    'has_different_city_builds' => true,
                    'different_city_build_count' => 1,
                    'recommendation' => [
                        'calculated_at' => '2026-12-17T04:10:00+00:00',
                        'infra_needed' => 2000.0,
                        'land_used' => 1500.0,
                        'converted_profit_per_day' => 412503.18,
                        'build' => ['infra_needed' => 2000, 'imp_total' => 40, 'imp_nuclearpower' => 1, 'imp_farm' => 0, 'imp_bank' => 5],
                    ],
                    'expected_build' => ['coal_power' => 0, 'nuclear_power' => 1, 'farm' => 0, 'bank' => 5],
                    'first_city' => [
                        'id' => 998877,
                        'name' => 'Analytical Engine',
                        'infrastructure' => 1900.0,
                        'land' => 1500.0,
                        'powered' => true,
                        'matches' => false,
                        'infrastructure_shortfall' => 100.0,
                        'land_shortfall' => 0.0,
                        'change_count' => 3,
                        'differences' => [
                            ['field' => 'nuclear_power', 'label' => 'Nuclear Power', 'actual' => 0, 'recommended' => 1, 'delta' => 1],
                            ['field' => 'coal_power', 'label' => 'Coal Power', 'actual' => 2, 'recommended' => 0, 'delta' => -2],
                        ],
                    ],
                ]],
                'links' => ['first' => '…/admin/audits/city-builds?page=1', 'last' => '…/admin/audits/city-builds?page=1', 'prev' => null, 'next' => null],
                'meta' => [
                    'current_page' => 1,
                    'per_page' => 25,
                    'total' => 1,
                    'last_page' => 1,
                    'summary' => [
                        'members' => 1,
                        'cities' => 21,
                        'matching_cities' => 20,
                        'cities_needing_changes' => 1,
                        'members_with_mixed_builds' => 1,
                        'missing_recommendations' => 0,
                    ],
                ],
            ],
            'notes' => [
                '`meta.summary` adds up the members on the returned page only, like the totals on the website page.',
                '`status` is `compliant`, `needs_changes`, `missing` (no recommendation yet) or `outdated` (calculated by an older version of the model). `recommendation_status` is `ready`, `missing` or `outdated`.',
                'When the recommendation is not `ready`, nothing is compared: the counts are 0, `expected_build` and `first_city` are `null`, and `recommendation` is `null` (missing) or has only `calculated_at` filled in, with its other fields `null` (outdated).',
                '`first_city` details the nation\'s oldest city only. `has_different_city_builds` and `different_city_build_count` say how many other cities are built differently from that first city.',
                '`recommendation.build` is the build as it can be imported into the game. `expected_build` is the same build keyed by this site\'s improvement names (the keys used in `differences[].field`); the full list of keys is longer than this example.',
                '`delta` is `recommended - actual`.',
                'Only nations that hold a member position in the alliance and are not in vacation mode are listed; applicants and outsiders are not.',
            ],
        ],
        'api.v1.staff.audits.city-builds.recommendations.regenerate' => [
            'summary' => 'Recalculate one member\'s build',
            'description' => 'Queues a new city build recommendation for one member nation. The call returns immediately; the recommendation is replaced when the background calculation finishes.',
            'path' => ['nation' => ['type' => 'integer', 'description' => 'Nation ID of an eligible member.', 'example' => 123456]],
            'response_status' => 202,
            'response' => ['data' => ['queued' => true, 'nation_id' => 123456, 'message' => 'Build recommendation queued for Lovelace.']],
            'errors' => [
                '404' => 'The nation is unknown, or it does not hold a member position in the alliance, or it is in vacation mode.',
                '503' => $buildInputsUnavailable,
            ],
            'notes' => ['Watch `recommendation.calculated_at` in the city build audit list to see when the new recommendation is in.'],
        ],
        'api.v1.staff.audits.city-builds.recommendations.regenerate-all' => [
            'summary' => 'Recalculate every member\'s build',
            'description' => 'Queues new city build recommendations for all eligible members as one background batch, and removes recommendations of nations that are no longer eligible.',
            'response_status' => 202,
            'response' => ['data' => ['queued' => true, 'members' => 84, 'message' => 'Queued build recommendations for 84 members.']],
            'errors' => ['503' => $buildInputsUnavailable],
            'notes' => ['This is a heavy job. The site already refreshes recommendations on its own schedule, so only call it after something changed for everyone.'],
        ],
    ],
];
