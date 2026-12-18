<?php

return (static function (): array {
    $zero = ['coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0];

    $entry = [
        'id' => 55021,
        'date' => '2026-12-16',
        'recorded_at' => '2026-12-16T18:04:11+00:00',
        'direction' => 'expense',
        'category' => 'grant',
        'category_label' => 'Grants',
        'description' => 'Rebuild Grant for Lovelace',
        'resources' => ['money' => 5000000, ...$zero, 'steel' => 1500],
        'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
        'account' => ['id' => 12, 'name' => 'Primary'],
        'source_type' => 'grant_application',
        'source_id' => 640,
    ];

    $filters = ['direction' => 'both', 'categories' => [], 'search' => null, 'resource' => null, 'sort' => 'date', 'sort_direction' => 'desc'];

    $ledgerQuery = [
        'direction' => ['type' => 'string', 'description' => 'Only income, only expenses, or both.', 'enum' => ['both', 'income', 'expense'], 'default' => 'both'],
        'categories[]' => ['type' => 'array', 'description' => 'Only these category keys, up to 25. Repeat the parameter for several. Unknown keys are ignored.', 'example' => ['grant', 'tax']],
        'search' => ['type' => 'string', 'description' => 'Text to look for in the description, nation or account, up to 120 characters.'],
        'resource' => ['type' => 'string', 'description' => 'Only entries that moved this resource.', 'enum' => ['money', 'coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food']],
    ];

    $grade = [
        'id' => 2,
        'name' => 'Officer',
        'weekly_amount' => 7000000,
        'daily_amount' => 1000000,
        'is_enabled' => true,
        'created_at' => '2026-03-02T09:00:00+00:00',
        'updated_at' => '2026-11-30T17:20:00+00:00',
    ];

    $member = [
        'id' => 18,
        'nation_id' => 123456,
        'payroll_grade_id' => 2,
        'is_active' => true,
        'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada', 'alliance_id' => 877, 'alliance_name' => 'Example Alliance'],
        'grade' => ['id' => 2, 'name' => 'Officer', 'weekly_amount' => 7000000, 'is_enabled' => true],
        'created_at' => '2026-03-02T09:05:00+00:00',
        'updated_at' => '2026-03-02T09:05:00+00:00',
    ];

    $gradePath = ['payrollGrade' => ['type' => 'integer', 'description' => 'Payroll grade ID.', 'example' => 2]];
    $memberPath = ['payrollMember' => ['type' => 'integer', 'description' => 'Payroll member ID (not the nation ID).', 'example' => 18]];

    $gradeBody = [
        'name' => ['type' => 'string', 'required' => true, 'description' => 'Grade name, unique, up to 255 characters.', 'example' => 'Officer'],
        'weekly_amount' => ['type' => 'number', 'required' => true, 'description' => 'Money paid per week, zero or more. Payroll pays one seventh of it each day.', 'example' => 7000000],
        'is_enabled' => ['type' => 'boolean', 'description' => 'Whether members on this grade are paid.', 'example' => true],
    ];

    return [
        'key' => 'staff-finance-reports',
        'title' => 'Finance reports and payroll',
        'audience' => 'staff',
        'order' => 74,
        'summary' => 'Read the tax dashboard and the alliance finance ledger, and manage payroll grades and the nations on payroll. Payroll changes decide who the daily payroll run pays and how much, so they count as dangerous endpoints.',
        'endpoints' => [
            'api.v1.staff.taxes.show' => [
                'summary' => 'Get the tax dashboard',
                'description' => 'Tax income over the last 30 days, how it compares with the 30 days before, and whether the tax import is up to date.',
                'response' => ['data' => [
                    'period' => [
                        'starts_at' => '2026-11-18T00:00:00+00:00',
                        'ends_at' => '2026-12-17T23:59:59+00:00',
                        'record_count' => 2140,
                        'total_money' => 1830000000,
                        'average_daily_money' => 61000000,
                        'resource_totals' => $zero,
                        'latest_recorded_at' => '2026-12-17T12:00:00+00:00',
                    ],
                    'trend' => [
                        'previous_starts_at' => '2026-10-19T00:00:00+00:00',
                        'previous_ends_at' => '2026-11-17T23:59:59+00:00',
                        'previous_money' => 1710000000,
                        'delta_money' => 120000000,
                        'percent_change' => 7.02,
                        'direction' => 'up',
                    ],
                    'freshness' => [
                        'status' => 'fresh',
                        'oldest_successful_at' => '2026-12-17T13:02:00+00:00',
                        'latest_attempted_at' => '2026-12-17T13:02:00+00:00',
                        'expected_interval_minutes' => 60,
                        'stale_after_minutes' => 120,
                        'exceptions' => [],
                    ],
                    'daily_resource_totals' => ['money' => [['day' => '2026-11-18', 'total' => 59800000], ['day' => '2026-11-19', 'total' => 61250000]]],
                    'ledger_filters' => ['from' => '2026-11-18', 'to' => '2026-12-17', 'direction' => 'income', 'categories' => ['tax']],
                ]],
                'notes' => [
                    '`trend.direction` is `up`, `down`, `flat` or `new` (no tax in the previous period). `percent_change` is null for `new`.',
                    '`freshness.status` is `fresh`, `stale`, `missing` or `failed`. Each problem is listed in `freshness.exceptions` with `alliance_id`, `type`, `message` and `occurred_at`.',
                    '`daily_resource_totals` has one list of 30 days per resource, and is empty when the period has no tax records.',
                    '`ledger_filters` (the query that shows the same tax income in `GET /admin/finance`) is only present when you also hold `view-financial-reports`.',
                ],
            ],
            'api.v1.staff.finance.index' => [
                'summary' => 'Read the finance ledger',
                'description' => 'Ledger entries for a date range, with the totals and a per-day income and expense series for the same filters. Without dates the range is the last 14 days.',
                'query' => [
                    'from' => ['type' => 'string', 'description' => 'First day, `YYYY-MM-DD`. Defaults to 14 days ago.', 'example' => '2026-12-01'],
                    'to' => ['type' => 'string', 'description' => 'Last day, `YYYY-MM-DD`. Defaults to today.', 'example' => '2026-12-17'],
                    ...$ledgerQuery,
                    'sort' => ['type' => 'string', 'description' => 'Order entries by date or by money amount.', 'enum' => ['date', 'amount'], 'default' => 'date'],
                    'sort_direction' => ['type' => 'string', 'description' => 'Sort order.', 'enum' => ['asc', 'desc'], 'default' => 'desc'],
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Entries per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [$entry],
                    'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1],
                    'summary' => [
                        'from' => '2026-12-16',
                        'to' => '2026-12-17',
                        'filters' => $filters,
                        'totals' => ['income' => 61000000, 'expense' => 5000000, 'net' => 56000000],
                        'daily' => [
                            ['date' => '2026-12-16', 'income' => 0, 'expense' => 5000000, 'net' => -5000000],
                            ['date' => '2026-12-17', 'income' => 61000000, 'expense' => 0, 'net' => 61000000],
                        ],
                        'best_day' => ['date' => '2026-12-17', 'income' => 61000000, 'expense' => 0, 'net' => 61000000],
                        'worst_day' => ['date' => '2026-12-16', 'income' => 0, 'expense' => 5000000, 'net' => -5000000],
                        'categories' => [
                            ['key' => 'grant', 'label' => 'Grants', 'total' => 5000000, 'daily' => ['2026-12-16' => 5000000, '2026-12-17' => 0]],
                        ],
                    ],
                ],
                'errors' => ['422' => 'A date is not in `YYYY-MM-DD` format or a filter value is not allowed.'],
                'notes' => [
                    '`summary` covers the whole filtered range, not just the current page. Totals and the daily series count money only; each entry lists every resource.',
                    'If `from` is later than `to` the two are swapped.',
                    'Summary figures are cached for up to 10 minutes.',
                    'The CSV export stays on the website.',
                ],
            ],
            'api.v1.staff.finance.days.show' => [
                'summary' => 'Read one day of the ledger',
                'description' => 'Every ledger entry recorded for one day that matches the filters, newest first, without paging.',
                'path' => ['date' => ['type' => 'string', 'description' => 'The day, `YYYY-MM-DD`.', 'example' => '2026-12-16']],
                'query' => $ledgerQuery,
                'response' => ['data' => [
                    'date' => '2026-12-16',
                    'filters' => $filters,
                    'totals' => ['income' => 0, 'expense' => 5000000],
                    'entries' => [$entry],
                ]],
                'errors' => ['404' => '`invalid_date`: the date is not a real calendar day in `YYYY-MM-DD` format.'],
            ],
            'api.v1.staff.payroll.index' => [
                'summary' => 'Get payroll',
                'description' => 'All payroll grades, every nation on payroll (active first) and what payroll currently costs per day and per week.',
                'response' => ['data' => [
                    'weekly_total' => 7000000,
                    'daily_total' => 1000000,
                    'grades' => [$grade],
                    'members' => [$member],
                ]],
                'notes' => [
                    'The totals count only active members on an enabled grade.',
                    'Payroll runs once a day and credits `daily_amount` to the member\'s first unfrozen account.',
                    'Reading payroll is not dangerous. Every change to a grade or a member is, because the next payroll run pays out whatever the lists say.',
                ],
            ],
            'api.v1.staff.payroll.grades.store' => [
                'summary' => 'Create a payroll grade',
                'body' => $gradeBody,
                'response' => ['data' => $grade],
                'errors' => ['422' => 'The name is already used or the amount is negative.'],
                'notes' => [
                    '`is_enabled` defaults to true when creating.',
                    'A retry with the same Idempotency-Key returns the first response and does not create a second grade.',
                ],
            ],
            'api.v1.staff.payroll.grades.update' => [
                'summary' => 'Update a payroll grade',
                'description' => 'Replaces the name, weekly amount and enabled state of a grade. Members on the grade are paid the new amount from the next daily run.',
                'path' => $gradePath,
                'body' => $gradeBody,
                'response' => ['data' => $grade],
                'errors' => ['422' => 'The name is already used by another grade or the amount is negative.'],
                'notes' => ['Always send `is_enabled`. As on the admin form, an update that leaves it out switches the grade off.'],
            ],
            'api.v1.staff.payroll.grades.destroy' => [
                'summary' => 'Delete a payroll grade',
                'description' => 'Removes the grade. Members still assigned to it stay on the list but are no longer paid until they are moved to another grade.',
                'path' => $gradePath,
                'response' => ['data' => ['deleted' => true, 'id' => 2]],
            ],
            'api.v1.staff.payroll.members.store' => [
                'summary' => 'Put a nation on payroll',
                'description' => 'Adds a nation to payroll on the given grade. If the nation is already on the list, its grade is changed and it is made active again.',
                'body' => [
                    'nation_id' => ['type' => 'integer', 'required' => true, 'description' => 'Nation to pay. It must be in your alliance group.', 'example' => 123456],
                    'payroll_grade_id' => ['type' => 'integer', 'required' => true, 'description' => 'Grade the nation is paid at.', 'example' => 2],
                ],
                'response' => ['data' => $member],
                'errors' => ['422' => 'The nation or grade does not exist, or the nation is not in your alliance group.'],
            ],
            'api.v1.staff.payroll.members.update' => [
                'summary' => 'Change a payroll member',
                'path' => $memberPath,
                'body' => [
                    'payroll_grade_id' => ['type' => 'integer', 'required' => true, 'description' => 'Grade the nation is paid at.', 'example' => 2],
                    'is_active' => ['type' => 'boolean', 'required' => true, 'description' => 'False pauses payouts for this nation without removing it.', 'example' => true],
                ],
                'response' => ['data' => $member],
                'errors' => ['422' => 'The grade does not exist or `is_active` is missing.'],
            ],
            'api.v1.staff.payroll.members.destroy' => [
                'summary' => 'Take a nation off payroll',
                'description' => 'Stops payouts for the nation. The row is kept and marked inactive, exactly as the Remove button on the admin page does, so it still appears in `GET /admin/payroll`.',
                'path' => $memberPath,
                'response' => ['data' => [...$member, 'is_active' => false]],
            ],
        ],
    ];
})();
