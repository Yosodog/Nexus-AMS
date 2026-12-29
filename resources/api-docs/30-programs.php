<?php

$resources = ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'];

$directDeposit = [
    'available' => true,
    'unavailable_reason' => null,
    'enrolled' => true,
    'disenrollment_pending' => false,
    'growth_circles_enrolled' => false,
    'enrollment' => [
        'account_id' => 12,
        'account' => ['id' => 12, 'name' => 'Primary'],
        'enrolled_at' => '2026-10-02T11:45:09+00:00',
        'disenrollment_requested_at' => null,
    ],
    'tax_bracket' => [
        'city_number' => 21,
        'rates' => [
            'money' => 30, 'coal' => 20, 'oil' => 20, 'uranium' => 20, 'iron' => 20, 'bauxite' => 20,
            'lead' => 20, 'gasoline' => 35, 'munitions' => 35, 'steel' => 35, 'aluminum' => 35, 'food' => 20,
        ],
    ],
];

$growthCircles = [
    'configured' => true,
    'enrolled' => true,
    'paused' => false,
    'eligibility' => ['eligible' => true, 'reason' => null],
    'direct_deposit_enrolled' => false,
    'enrollment' => [
        'account_id' => 12,
        'account' => ['id' => 12, 'name' => 'Primary'],
        'enrolled_at' => '2026-11-20T16:30:00+00:00',
    ],
    'recent_distributions' => [
        [
            'cycle_date' => '2026-12-16',
            'account_id' => 12,
            'resources' => ['coal' => 0, 'oil' => 0, 'uranium' => 42.5, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'food' => 6300],
        ],
    ],
];

$mmrAssistant = [
    'program_enabled' => true,
    'preferences' => [
        'enabled' => true,
        'auto_cover_resource_deficits' => false,
        'account_id' => 12,
        'account' => ['id' => 12, 'name' => 'Primary'],
        'allocations' => [...array_fill_keys($resources, 0), 'gasoline' => 10, 'munitions' => 10, 'steel' => 15],
    ],
    'resources' => [
        ['resource' => 'coal', 'purchasable' => true, 'surcharge_percent' => 5, 'price' => 3780],
        ['resource' => 'food', 'purchasable' => false, 'surcharge_percent' => 0, 'price' => 128],
    ],
    'latest_after_tax_income' => 1850000,
    'automatic_plan' => [
        'status' => 'available',
        'total_spend' => 412300.5,
        'target_spend' => 412300.5,
        'coverage_percent' => 100,
        'projection_calculated_at' => '2026-12-17T12:00:05+00:00',
        'unavailable_resources' => ['food'],
        'purchases' => [
            ['resource' => 'gasoline', 'quantity' => 98.5, 'target_quantity' => 98.5, 'spend' => 412300.5, 'price' => 4185.79],
        ],
    ],
    'recent_purchases' => [
        [
            'id' => 5102,
            'account_id' => 12,
            'account' => ['id' => 12, 'name' => 'Primary'],
            'allocation_mode' => 'manual',
            'total_spent' => 647500,
            'resources' => [
                'gasoline' => ['quantity' => 44.2, 'price' => 4185.79],
                'steel' => ['quantity' => 61.1, 'price' => 4541.2],
            ],
            'purchased_at' => '2026-12-17T12:00:41+00:00',
        ],
    ],
];

$allocationBody = [];

foreach ($resources as $resource) {
    $allocationBody["{$resource}_pct"] = [
        'type' => 'number',
        'description' => "Percent of each deposit's money to spend on {$resource}, 0 to 100. Leave out to keep the saved value.",
    ];
}

return [
    'key' => 'programs',
    'title' => 'Direct Deposit, Growth Circles and MMR Assistant',
    'audience' => 'member',
    'order' => 30,
    'summary' => 'Three programs tied to your in-game tax bracket. Direct Deposit puts you on a bracket whose taxes come back into one of your alliance accounts. Growth Circles replaces that with a daily delivery of raw resources. The MMR Assistant spends part of each Direct Deposit on war resources for you.',
    'endpoints' => [
        'api.v1.direct-deposit.show' => [
            'summary' => 'Get your Direct Deposit status',
            'description' => 'Whether your nation is enrolled in Direct Deposit, which account deposits go to, the share of each resource the alliance keeps, and whether you could enroll right now.',
            'response' => ['data' => $directDeposit],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`available` is false when Direct Deposit is not set up for your alliance; `unavailable_reason` says why. Enrolling is refused until it is true.',
                '`tax_bracket.rates` is the percent of each taxed resource the alliance keeps, for your city count. The rest is deposited into your account. `tax_bracket.city_number` 0 means the default bracket applies to you. `tax_bracket` is `null` when none is configured.',
                '`disenrollment_pending: true` means you asked to leave and the game has not yet moved you back to your old tax bracket. You still count as enrolled until it does.',
                '`enrolled` is false and `enrollment.account` is `null` if the enrolled account was deleted. Enroll again with another account.',
            ],
        ],
        'api.v1.direct-deposit.enrollment.store' => [
            'summary' => 'Enroll in Direct Deposit',
            'description' => 'Enrolls your nation and moves it to the Direct Deposit tax bracket in game. If you are already enrolled, this changes the account deposits go to.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your accounts that is not frozen. Deposits go into it.', 'example' => 12],
            ],
            'response' => ['data' => $directDeposit],
            'errors' => [
                '422' => 'The account is not yours, is frozen or was deleted (validation error on `account_id`); or, with `code: request_rejected`: Direct Deposit is not available for your alliance, you are enrolled in Growth Circles, or your disenrollment is still pending.',
            ],
            'notes' => [
                'The tax bracket change is sent to the game in the background, so it can take a moment to show in game.',
                'You cannot be in Direct Deposit and Growth Circles at once. Staff have to remove you from Growth Circles first.',
            ],
        ],
        'api.v1.direct-deposit.enrollment.destroy' => [
            'summary' => 'Leave Direct Deposit',
            'description' => 'Asks to take your nation off Direct Deposit. It is not instant: the enrollment stays, and deposits keep arriving, until the game has put you back on your previous tax bracket.',
            'response' => [
                'data' => [
                    ...$directDeposit,
                    'disenrollment_pending' => true,
                    'enrollment' => [...$directDeposit['enrollment'], 'disenrollment_requested_at' => '2026-12-17T14:03:11+00:00'],
                ],
                'meta' => [
                    'disenrollment_queued' => true,
                    'message' => 'Your Direct Deposit disenrollment was queued. Deposits remain protected until your previous tax bracket is restored.',
                ],
            ],
            'notes' => [
                'Calling this when you are not enrolled, or when leaving is already pending, is not an error: it returns 200 with `meta.disenrollment_queued: false`.',
                'Poll `GET /direct-deposit` until `enrollment` is `null` to know it finished.',
            ],
        ],
        'api.v1.growth-circles.show' => [
            'summary' => 'Get your Growth Circles status',
            'description' => 'Whether your nation is enrolled in Growth Circles, whether it qualifies right now, and what the last few daily deliveries contained.',
            'response' => ['data' => $growthCircles],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                '`configured` is false when the alliance has not set Growth Circles up; enrolling is refused then.',
                '`paused: true` means you are enrolled but do not qualify today (`eligibility.reason` says why: vacation mode, beige, applicant, or outside the alliance). Deliveries resume by themselves once you qualify again.',
                '`recent_distributions` holds up to 7 deliveries, newest first. `cycle_date` is a UTC date.',
                '`direct_deposit_enrolled: true` means enrolling in Growth Circles will take you off Direct Deposit.',
            ],
        ],
        'api.v1.growth-circles.enrollment.store' => [
            'summary' => 'Enroll in Growth Circles',
            'description' => 'Enrolls your nation and moves it to the Growth Circles tax bracket in game. If you are already enrolled, this changes the account deliveries go to. If you are in Direct Deposit, you are switched over.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your accounts. Daily deliveries go into it.', 'example' => 12],
            ],
            'response' => ['data' => $growthCircles],
            'errors' => [
                '422' => 'The account is not yours (validation error on `account_id`); or, with `code: request_rejected`: your nation does not qualify (the message gives the reason) or Growth Circles is not configured.',
            ],
            'notes' => [
                'There is no endpoint to leave Growth Circles. Ask staff to remove you.',
                'The tax bracket change is sent to the game in the background.',
            ],
        ],
        'api.v1.mmr-assistant.show' => [
            'summary' => 'Get your MMR Assistant settings',
            'description' => 'Your MMR Assistant preferences, what each resource costs through it today, a preview of what automatic mode would buy, and your last purchases.',
            'response' => ['data' => $mmrAssistant],
            'errors' => ['403' => 'Your account is not linked to a synced nation.'],
            'notes' => [
                'The assistant runs each time a Direct Deposit arrives: it keeps part of the money and puts the resources it buys into `preferences.account`. It does nothing unless you are enrolled in Direct Deposit.',
                '`program_enabled: false` means staff have switched the assistant off for everyone. Your preferences are kept but nothing is bought.',
                '`preferences` is `null` until you save some. `allocations` are the percent of each deposit\'s money spent per resource in manual mode. With `auto_cover_resource_deficits: true` the assistant ignores them and buys what your nation is projected to run short of.',
                '`resources[].price` is the 24 hour average market price plus `surcharge_percent`. A resource with `purchasable: false` is never bought.',
                '`automatic_plan` is only present while your assistant is enabled. Its `status` is `available`, `no_deficits`, `no_purchasable_deficits`, `projection_unavailable` (no recent projection for your nation, so automatic purchases pause) or `inactive` (the program is off, or the saved account is frozen or gone). It is a preview based on `latest_after_tax_income`, your most recent deposit.',
                '`recent_purchases` holds up to 10 purchases, newest first; `resources` lists only what was bought.',
            ],
        ],
        'api.v1.mmr-assistant.update' => [
            'summary' => 'Save your MMR Assistant settings',
            'description' => 'Saves your preferences and returns the same data as `GET /mmr-assistant`. Fields you leave out keep their saved value, except `account_id`, which is always required.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your accounts that is not frozen. Purchased resources go into it.', 'example' => 12],
                'enabled' => ['type' => 'boolean', 'description' => 'Turn the assistant on or off for your nation.', 'example' => true],
                'auto_cover_resource_deficits' => ['type' => 'boolean', 'description' => 'true: buy what your nation is projected to run short of. false: use the percentages below.', 'example' => false],
                ...$allocationBody,
            ],
            'response' => ['data' => $mmrAssistant],
            'response_status' => 200,
            'errors' => [
                '422' => 'The account is not yours, is frozen or was deleted; a percentage is outside 0 to 100; or the percentages add up to more than 100 (reported under `allocation_total`).',
            ],
            'notes' => [
                'To switch the assistant off, send `{"account_id": 12, "enabled": false}`. Your percentages are kept.',
                'Saving works even while `program_enabled` is false; it just has no effect until staff turn the program back on.',
            ],
        ],
    ],
];
