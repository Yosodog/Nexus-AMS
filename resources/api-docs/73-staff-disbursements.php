<?php

return (static function (): array {
    $zero = ['coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0];

    $target = [
        'nation_id' => ['type' => 'integer', 'required' => true, 'description' => 'Nation that receives the aid.', 'example' => 123456],
        'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'Bank account that is credited. It must belong to that nation.', 'example' => 12],
    ];

    $record = ['id' => 640, 'nation_id' => 123456, 'account_id' => 12, 'status' => 'approved', 'approved_at' => '2026-12-17T14:02:11+00:00'];

    $errors = static fn (string $unprocessable): array => [
        '403' => 'You are missing one of the two permissions, or the nation is your own. Sending aid to your own nation is always refused; `bypass-self-restrictions` does not change that.',
        '422' => $unprocessable.' Also returned when the Idempotency-Key was already used for a different kind of manual disbursement.',
        '503' => 'The Politics & War API is having issues. Nothing was sent.',
    ];

    $notes = [
        'This endpoint needs **both** listed permissions, not one of them.',
        'The account is credited inside the bank. Nothing is sent to the nation in the game; the member withdraws it as usual.',
        'The Idempotency-Key is stored with the disbursement. Repeating the request with the same key never pays twice, even after the 24 hour replay window: you get the first record back with `created: false` and status 200. An `idempotency_key` field in the body is ignored.',
    ];

    $resource = static fn (string $name): array => [
        'type' => 'integer',
        'description' => "Whole amount of {$name} to send.",
    ];

    return [
        'key' => 'staff-disbursements',
        'title' => 'Manual disbursements',
        'audience' => 'staff',
        'order' => 73,
        'summary' => 'Send a grant, city grant, loan or war aid straight to a member account without the member applying first. The normal eligibility checks are skipped, so every call is audited.',
        'endpoints' => [
            'api.v1.staff.manual-disbursements.grants' => [
                'summary' => 'Send a grant manually',
                'description' => 'Creates an application for the grant on the member\'s behalf, approves it at once and credits the grant\'s resources to the account.',
                'body' => [
                    'grant_id' => ['type' => 'integer', 'required' => true, 'description' => 'Grant program to pay out.', 'example' => 4],
                    ...$target,
                ],
                'response' => ['data' => [
                    'type' => 'grant',
                    'created' => true,
                    'record' => [...$record, 'grant_id' => 4, 'grant_name' => 'Rebuild Grant', 'resources' => ['money' => 5000000, ...$zero, 'steel' => 1500]],
                ]],
                'errors' => $errors('Validation failed, the account does not belong to the nation, the grant is disabled, or the nation already has a pending application for that grant.'),
                'notes' => $notes,
            ],
            'api.v1.staff.manual-disbursements.city-grants' => [
                'summary' => 'Send a city grant manually',
                'description' => 'Creates a city grant request for the member, approves it at once and credits the money to the account.',
                'body' => [
                    'city_grant_id' => ['type' => 'integer', 'required' => true, 'description' => 'City grant tier to pay out.', 'example' => 9],
                    ...$target,
                    'city_number' => ['type' => 'integer', 'description' => 'City the grant pays for. Defaults to the tier\'s city number.', 'example' => 21],
                    'grant_amount' => ['type' => 'integer', 'description' => 'Whole amount of money to credit. Defaults to the amount calculated for that city from the tier.', 'example' => 150000000],
                ],
                'response' => ['data' => [
                    'type' => 'city_grant',
                    'created' => true,
                    'record' => [...$record, 'city_number' => 21, 'grant_amount' => 150000000],
                ]],
                'errors' => $errors('Validation failed, the account does not belong to the nation, the tier is disabled, the amount could not be calculated, or the nation already has a pending city grant request.'),
                'notes' => $notes,
            ],
            'api.v1.staff.manual-disbursements.loans' => [
                'summary' => 'Send a loan manually',
                'description' => 'Creates a loan for the member with the terms you give, approves it at once and credits the amount to the account. Repayments then follow the normal weekly schedule.',
                'body' => [
                    ...$target,
                    'amount' => ['type' => 'number', 'required' => true, 'description' => 'Money to lend, at least 1, at most two decimals.', 'example' => 25000000],
                    'interest_rate' => ['type' => 'number', 'required' => true, 'description' => 'Weekly interest rate in percent, 0 to 100, at most two decimals.', 'example' => 2.5],
                    'term_weeks' => ['type' => 'integer', 'required' => true, 'description' => 'Number of weekly payments, 1 to 52.', 'example' => 12],
                ],
                'response' => ['data' => [
                    'type' => 'loan',
                    'created' => true,
                    'record' => [...$record, 'amount' => 25000000, 'remaining_balance' => 25000000, 'interest_rate' => 2.5, 'term_weeks' => 12, 'next_due_date' => '2026-12-24T00:00:00+00:00'],
                ]],
                'errors' => $errors('Validation failed or the account does not belong to the nation.'),
                'notes' => $notes,
            ],
            'api.v1.staff.manual-disbursements.war-aid' => [
                'summary' => 'Send war aid manually',
                'description' => 'Creates a war aid request for the member, approves it at once and credits the resources to the account.',
                'body' => [
                    ...$target,
                    'note' => ['type' => 'string', 'description' => 'Reason for the aid, up to 255 characters. Defaults to "Manual war aid disbursement".', 'example' => 'Counter support against Rose'],
                    'money' => [...$resource('money'), 'example' => 10000000],
                    'coal' => $resource('coal'),
                    'oil' => $resource('oil'),
                    'uranium' => $resource('uranium'),
                    'iron' => $resource('iron'),
                    'bauxite' => $resource('bauxite'),
                    'lead' => $resource('lead'),
                    'gasoline' => $resource('gasoline'),
                    'munitions' => [...$resource('munitions'), 'example' => 3000],
                    'steel' => $resource('steel'),
                    'aluminum' => $resource('aluminum'),
                    'food' => $resource('food'),
                ],
                'response' => ['data' => [
                    'type' => 'war_aid',
                    'created' => true,
                    'record' => [...$record, 'note' => 'Counter support against Rose', 'resources' => ['money' => 10000000, ...$zero, 'munitions' => 3000]],
                ]],
                'errors' => $errors('Validation failed, no resource amount above zero was given, or the account does not belong to the nation.'),
                'notes' => $notes,
            ],
        ],
    ];
})();
