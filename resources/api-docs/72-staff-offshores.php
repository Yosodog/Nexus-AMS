<?php

return (static function (): array {
    $zero = ['coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0];

    $offshore = [
        'id' => 3,
        'name' => 'Vault One',
        'alliance_id' => 9911,
        'enabled' => true,
        'priority' => 1,
        'direct_deposit_enabled' => false,
        'guardrails' => ['money' => 250000000],
        'balances' => ['money' => 912345678, ...$zero, 'steel' => 40000],
        'balances_cached_at' => '2026-12-17T12:00:00+00:00',
    ];

    $transfer = [
        'id' => 58,
        'status' => 'completed',
        'message' => 'Transfer completed successfully.',
        'source_type' => 'main',
        'source_offshore' => null,
        'destination_type' => 'offshore',
        'destination_offshore' => ['id' => 3, 'name' => 'Vault One', 'alliance_id' => 9911],
        'resources' => ['money' => 50000000, 'steel' => 2500],
        'resources_hidden' => false,
        'note' => 'Weekly top up',
        'requested_by' => ['id' => 7, 'name' => 'Grace'],
        'created_at' => '2026-12-17T14:02:09+00:00',
        'completed_at' => '2026-12-17T14:02:11+00:00',
    ];

    $offshorePath = ['offshore' => ['type' => 'integer', 'description' => 'Offshore ID.', 'example' => 3]];

    $transferErrors = static fn (string $unprocessable): array => [
        '409' => '`reconciliation_required`: the game did not confirm the transfer. It was recorded with status `reconciliation_required` and will not be sent again for this Idempotency-Key. Check the bank history in the game before doing anything else.',
        '422' => $unprocessable,
        '503' => 'The Politics & War API is having issues. Nothing was sent.',
    ];

    return [
        'key' => 'staff-offshores',
        'title' => 'Offshores and the main bank',
        'audience' => 'staff',
        'order' => 72,
        'summary' => 'See what the main alliance bank and each offshore hold, refresh those balances from the game and move resources between the main bank and an offshore.',
        'endpoints' => [
            'api.v1.staff.offshores.index' => [
                'summary' => 'List offshores and balances',
                'description' => 'Every offshore (enabled first, then by priority) with its cached balances, the cached main bank balances and the 15 most recent transfers.',
                'response' => ['data' => [
                    'main_bank' => ['balances' => ['money' => 87654321, ...$zero], 'balances_cached_at' => '2026-12-17T12:00:00+00:00'],
                    'offshores' => [$offshore],
                    'recent_transfers' => [$transfer],
                ]],
                'notes' => [
                    'Balances are the last values read from the game, not live. `balances_cached_at` says how old they are; call a refresh endpoint to update them.',
                    '`guardrails` are the minimum amounts the bank keeps in that offshore, keyed by resource.',
                    'Stored game API keys are never returned, and offshores cannot be created, edited, reordered or deleted through the API.',
                    'Transfer `status` is `pending`, `completed`, `failed` or `reconciliation_required`.',
                ],
            ],
            'api.v1.staff.offshores.refresh' => [
                'summary' => 'Refresh an offshore\'s balances',
                'description' => 'Reads the offshore\'s bank from the game and stores the result as the new cached balances.',
                'path' => $offshorePath,
                'response_status' => 200,
                'response' => ['data' => ['refreshed' => true, 'balances' => ['money' => 912345678, ...$zero, 'steel' => 40000]]],
                'errors' => ['503' => 'The Politics & War API is having issues.'],
                'notes' => ['`refreshed` is false and `balances` is null when the game returned nothing usable. The previous cached balances are kept in that case.'],
            ],
            'api.v1.staff.offshores.main-bank.refresh' => [
                'summary' => 'Refresh the main bank balances',
                'description' => 'Reads the main alliance bank from the game and stores the result as the new cached balances.',
                'response_status' => 200,
                'response' => ['data' => ['refreshed' => true, 'balances' => ['money' => 87654321, ...$zero]]],
                'errors' => ['503' => 'The Politics & War API is having issues.'],
                'notes' => ['`refreshed` is false and `balances` is null when the game returned nothing usable.'],
            ],
            'api.v1.staff.offshores.transfers.store' => [
                'summary' => 'Transfer between the main bank and an offshore',
                'description' => 'Sends resources from the main bank to one offshore, or pulls them from one offshore back to the main bank. The transfer is executed in the game before the response is returned.',
                'body' => [
                    'source_type' => ['type' => 'string', 'required' => true, 'description' => 'Where the resources come from.', 'enum' => ['main', 'offshore'], 'example' => 'main'],
                    'source_offshore_id' => ['type' => 'integer', 'description' => 'Offshore ID. Required when `source_type` is `offshore`.'],
                    'destination_type' => ['type' => 'string', 'required' => true, 'description' => 'Where the resources go. Must differ from `source_type`.', 'enum' => ['main', 'offshore'], 'example' => 'offshore'],
                    'destination_offshore_id' => ['type' => 'integer', 'description' => 'Offshore ID. Required when `destination_type` is `offshore`.', 'example' => 3],
                    'resources' => ['type' => 'object', 'required' => true, 'description' => 'Amounts to move, keyed by resource (`money`, `coal`, `oil`, `uranium`, `iron`, `bauxite`, `lead`, `gasoline`, `munitions`, `steel`, `aluminum`, `food`). At least one must be above zero.', 'example' => ['money' => 50000000, 'steel' => 2500]],
                    'note' => ['type' => 'string', 'description' => 'Note stored with the transfer and sent to the game, up to 255 characters.', 'example' => 'Weekly top up'],
                ],
                'response' => ['data' => ['replayed' => false, 'transfer' => $transfer]],
                'errors' => $transferErrors('Validation failed, or `transfer_failed`: the game refused the transfer (for example not enough resources). A failed transfer is recorded with status `failed` and nothing was moved.'),
                'notes' => [
                    'Offshore-to-offshore transfers are refused because they cannot be completed atomically. Move the resources to the main bank first, check that it completed, then start a second transfer.',
                    'The Idempotency-Key is also stored with the transfer. Repeating the same request with the same key never reaches the bank twice, even after the 24 hour replay window: you get the first transfer back with `replayed: true` and status 200.',
                    'A failure is remembered for its key too. To try again after fixing the cause, send a new Idempotency-Key.',
                ],
            ],
            'api.v1.staff.offshores.sweep' => [
                'summary' => 'Sweep the main bank into an offshore',
                'description' => 'Refreshes the main bank balances from the game and sends everything it holds to the offshore, with the note "Main bank sweep into NAME". There is no request body.',
                'path' => $offshorePath,
                'response' => ['data' => [
                    'swept' => true,
                    'message' => 'Main bank sweep dispatched to Vault One.',
                    'replayed' => false,
                    'transfer' => [...$transfer, 'resources' => ['money' => 87654321], 'note' => 'Main bank sweep into Vault One'],
                ]],
                'errors' => $transferErrors('`transfer_failed`: the game refused the transfer. Nothing was moved.'),
                'notes' => [
                    'When the main bank is already empty the response is 200 with `swept: false` and `transfer: null`.',
                    '`transfer.resources` is null and `resources_hidden` is true unless you also hold `view-offshores` or `view-financial-reports`. The sweep itself still runs.',
                    'The Idempotency-Key is stored with the transfer, so a repeated request never sweeps twice.',
                ],
            ],
        ],
    ];
})();
