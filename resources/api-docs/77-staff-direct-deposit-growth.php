<?php

$rates = [
    'money' => 25,
    'coal' => 10,
    'oil' => 10,
    'uranium' => 10,
    'iron' => 10,
    'bauxite' => 10,
    'lead' => 10,
    'gasoline' => 10,
    'munitions' => 10,
    'steel' => 10,
    'aluminum' => 10,
    'food' => 0,
];

$fallbackBracket = ['id' => 1, 'city_number' => 0, 'is_fallback' => true, 'rates' => [...$rates, 'money' => 10, 'food' => 10]];
$bracket = ['id' => 6, 'city_number' => 20, 'is_fallback' => false, 'rates' => $rates];

$ddEnrollment = [
    'id' => 44,
    'nation_id' => 123456,
    'status' => 'active',
    'alliance_id' => null,
    'offshore' => null,
    'account' => ['id' => 77, 'name' => 'Main'],
    'owner' => ['id' => 42, 'name' => 'Ada'],
    'enrolled_at' => '2026-09-14T12:30:00+00:00',
    'disenrollment_requested_at' => null,
];

$growthResources = ['coal' => 0, 'oil' => 0, 'uranium' => 12.5, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'food' => 1840.25];

$growthEnrollment = [
    'id' => 17,
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account' => ['id' => 78, 'name' => 'Growth Circles'],
    'enrolled_at' => '2026-10-02T08:00:00+00:00',
    'eligible' => true,
    'ineligible_reason' => null,
    'last_distribution' => ['cycle_date' => '2026-12-17', 'resources' => $growthResources],
    'seven_day_resources' => ['coal' => 0, 'oil' => 0, 'uranium' => 87.5, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'food' => 12881.75],
];

$distribution = [
    'id' => 5120,
    'cycle_date' => '2026-12-17',
    'nation_id' => 123456,
    'nation_name' => 'Lovelace',
    'account' => ['id' => 78, 'name' => 'Growth Circles'],
    'resources' => $growthResources,
    'created_at' => '2026-12-17T00:10:04+00:00',
];

$dangerousRefusal = 'Dangerous endpoints are turned off for this site (`code` is `dangerous_endpoints_disabled`) or the token lacks the payouts scope (`scope_missing`).';

$nationPath = ['nation' => ['type' => 'integer', 'description' => 'Nation ID.', 'example' => 123456]];

return [
    'key' => 'staff-direct-deposit-growth',
    'title' => 'Direct deposit and growth circles',
    'audience' => 'staff',
    'order' => 77,
    'summary' => 'See who is enrolled in direct deposit and growth circles, manage the direct deposit tax brackets and step in on a growth circle enrollment. Bracket changes decide how much of their income members are paid, so they are dangerous endpoints.',
    'endpoints' => [
        'api.v1.staff.direct-deposit.show' => [
            'summary' => 'Get direct deposit brackets and enrollments',
            'description' => 'The direct deposit tax brackets, ordered by city number, and every nation enrolled in direct deposit.',
            'response' => ['data' => ['brackets' => [$fallbackBracket, $bracket], 'enrollments' => [$ddEnrollment]]],
            'notes' => [
                'You need `view-dd` and also one of `view-accounts` or `manage-accounts`, because the admin page for this lives on the accounts dashboard.',
                'A bracket applies to nations with that many cities. `rates` are percentages from 0 to 100, one per resource: the share of taxed income the alliance keeps. The rest goes to the member\'s account.',
                'The bracket for city number 0 is the fallback for city counts without a bracket of their own.',
                'An enrollment `status` is `active` or `disenrollment_pending` (the member asked to leave and their in-game tax bracket is being restored).',
                '`offshore` and `alliance_id` are set when the nation is taxed through an offshore alliance instead of the main one.',
            ],
        ],
        'api.v1.staff.direct-deposit.brackets.store' => [
            'summary' => 'Create a direct deposit bracket',
            'description' => 'Creates the bracket for a city number. Every rate starts at 10%; change them with the update endpoint.',
            'body' => [
                'city_number' => ['type' => 'integer', 'required' => true, 'description' => 'City count the bracket applies to (0 or higher). Only one bracket may exist per city number.', 'example' => 20],
            ],
            'response' => ['data' => [...$bracket, 'rates' => array_fill_keys(array_keys($rates), 10)]],
            'errors' => ['403' => $dangerousRefusal, '422' => 'The city number is missing, negative or already has a bracket.'],
        ],
        'api.v1.staff.direct-deposit.brackets.update' => [
            'summary' => 'Set rates on direct deposit brackets',
            'description' => 'Writes the rates you send onto every selected bracket. Rates you leave out or send as null stay as they are.',
            'body' => [
                'selected' => ['type' => 'array', 'required' => true, 'description' => 'IDs of the brackets to change. At least one, no repeats.', 'example' => [6]],
                'rates' => ['type' => 'object', 'required' => true, 'description' => 'New rates keyed by resource (`money`, `coal`, `oil`, `uranium`, `iron`, `bauxite`, `lead`, `gasoline`, `munitions`, `steel`, `aluminum`, `food`), each from 0 to 100 with at most two decimals. At least one rate is needed.', 'example' => ['money' => 25, 'food' => 0]],
            ],
            'response' => ['data' => ['brackets' => [$fallbackBracket, $bracket]], 'meta' => ['updated_rates' => ['money' => 25, 'food' => 0]]],
            'errors' => ['403' => $dangerousRefusal, '422' => 'A bracket ID does not exist, a rate is outside 0 to 100 or names an unknown resource, or no rate was given.'],
            'notes' => [
                'The response lists every bracket after the change, not only the selected ones.',
                'New rates apply to tax income processed from now on.',
            ],
        ],
        'api.v1.staff.direct-deposit.brackets.destroy' => [
            'summary' => 'Delete direct deposit brackets',
            'description' => 'Deletes the selected brackets. Nations with that city count then use the fallback bracket.',
            'body' => [
                'selected' => ['type' => 'array', 'required' => true, 'description' => 'IDs of the brackets to delete.', 'example' => [6]],
            ],
            'response' => ['data' => ['brackets' => [$fallbackBracket]], 'meta' => ['deleted' => 1]],
            'errors' => ['403' => $dangerousRefusal, '422' => 'No IDs were sent, or one of them does not exist.'],
            'notes' => [
                'The fallback bracket (city number 0) is never deleted. If you select it, it is skipped without an error; check `meta.deleted` for how many were really removed.',
                'Send the IDs as a JSON body on the DELETE request.',
            ],
        ],
        'api.v1.staff.growth-circles.index' => [
            'summary' => 'List growth circle enrollments',
            'description' => 'Every nation enrolled in growth circles, oldest enrollment first, with whether it is eligible right now and what it has been given.',
            'response' => ['data' => ['enrollments' => [$growthEnrollment]]],
            'notes' => [
                'An enrolled nation that is not eligible is paused, not removed: it gets nothing on the daily run until it is eligible again. `ineligible_reason` says why (left the alliance, applicant, vacation mode, beige, no cities).',
                '`last_distribution` is null until the nation has received its first distribution.',
                '`seven_day_resources` totals the distributions of the last seven days.',
            ],
        ],
        'api.v1.staff.growth-circles.history' => [
            'summary' => 'List growth circle distributions',
            'description' => 'What the daily growth circle run handed out, newest first. One row per nation per day.',
            'query' => [
                'from' => ['type' => 'string', 'description' => 'Only distributions on or after this date (YYYY-MM-DD).'],
                'to' => ['type' => 'string', 'description' => 'Only distributions on or before this date (YYYY-MM-DD).'],
                'nation_id' => ['type' => 'integer', 'description' => 'Only distributions to this nation.'],
                'account_id' => ['type' => 'integer', 'description' => 'Only distributions into this account.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$distribution],
                'links' => ['first' => '...?page=1', 'last' => '...?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1],
            ],
            'errors' => ['422' => 'A filter is invalid, for example a date that is not written as YYYY-MM-DD.'],
        ],
        'api.v1.staff.growth-circles.enrollments.disenroll' => [
            'summary' => 'Remove a nation from growth circles',
            'description' => 'Ends the nation\'s growth circle enrollment and queues its previous in-game tax bracket to be put back.',
            'path' => $nationPath,
            'response' => ['data' => ['nation_id' => 123456, 'enrolled' => false]],
            'response_status' => 200,
            'errors' => ['404' => 'No nation with this ID is known to the site.'],
            'notes' => [
                'Calling it for a nation that is not enrolled changes nothing and still answers 200.',
                'The tax bracket change happens in the background a moment later. If the previous bracket cannot be restored, the fallback bracket is used.',
            ],
        ],
        'api.v1.staff.growth-circles.enrollments.reapply-bracket' => [
            'summary' => 'Re-apply the growth circle tax bracket',
            'description' => 'A recovery tool: queues the growth circles tax bracket to be assigned to the nation in game again, for when an enrolled nation ended up on the wrong bracket.',
            'path' => $nationPath,
            'response' => ['data' => ['nation_id' => 123456, 'queued' => true]],
            'response_status' => 200,
            'errors' => [
                '403' => 'You need both `manage-growth-circles` and `view-diagnostic-info`.',
                '404' => 'No nation with this ID is known to the site.',
                '422' => 'No growth circles tax bracket is configured (`code` is `tax_bracket_not_configured`).',
            ],
            'notes' => [
                'Both permissions are required, not just one of them.',
                'It does not check that the nation is enrolled. Only use it for nations that should be on the growth circles bracket.',
            ],
        ],
    ],
];
