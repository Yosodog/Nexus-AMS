<?php

$zero = [
    'money' => 0, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
    'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0,
];

$transfer = [
    'id' => 77,
    'status' => 'pending',
    'direction' => 'incoming',
    'from' => [
        'nation_id' => 654321,
        'nation_name' => 'Babbage',
        'leader_name' => 'Charles',
        'account_id' => 48,
        'account_name' => 'Main',
    ],
    'to' => [
        'nation_id' => 123456,
        'nation_name' => 'Lovelace',
        'leader_name' => 'Ada',
        'account_id' => 12,
        'account_name' => 'Primary',
    ],
    'resources' => [...$zero, 'money' => 500000, 'steel' => 250],
    'created_at' => '2026-12-17T14:03:11+00:00',
    'accepted_at' => null,
    'declined_at' => null,
    'canceled_at' => null,
];

$transferId = ['memberTransfer' => ['type' => 'integer', 'description' => 'ID of the member transfer.', 'example' => 77]];

return [
    'key' => 'member-transfers',
    'title' => 'Member transfers',
    'audience' => 'member',
    'order' => 12,
    'summary' => 'Transfers between two alliance members. The sender starts one with `POST /accounts/transfers`; the resources leave the sender\'s account at once and are held until the recipient accepts or declines, or the sender cancels.',
    'endpoints' => [
        'api.v1.member-transfers.index' => [
            'summary' => 'List your member transfers',
            'description' => 'Transfers you sent and transfers sent to you, newest first, including finished ones.',
            'query' => [
                'direction' => ['type' => 'string', 'description' => 'Only transfers sent to you (`incoming`) or sent by you (`outgoing`). Leave out for both.', 'enum' => ['incoming', 'outgoing']],
                'status' => ['type' => 'string', 'description' => 'Only transfers in this state. Leave out for all.', 'enum' => ['pending', 'accepted', 'declined', 'canceled']],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$transfer],
                'links' => ['first' => '…?page=1', 'last' => '…?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1],
            ],
            'errors' => ['422' => '`direction` or `status` is not one of the listed values.'],
            'notes' => [
                '`direction` in each row is from your point of view. Ask for `direction=incoming&status=pending` to get the transfers waiting for your answer, which is what the website shows.',
                'A name is `null` when the nation is no longer known or the account was deleted.',
            ],
        ],
        'api.v1.member-transfers.recipients' => [
            'summary' => 'Find a member to send to',
            'description' => 'Searches alliance members by nation name, leader name or exact nation ID and lists the accounts of each that can receive a transfer. Use an account `id` from the result as `to` in `POST /accounts/transfers`.',
            'query' => [
                'query' => ['type' => 'string', 'required' => true, 'description' => 'Text to search for, 2 to 100 characters.', 'example' => 'Babbage'],
                'limit' => ['type' => 'integer', 'description' => 'Most nations to return, 1 to 25.', 'default' => 10],
            ],
            'response' => [
                'data' => [[
                    'nation_id' => 654321,
                    'nation_name' => 'Babbage',
                    'leader_name' => 'Charles',
                    'accounts' => [['id' => 48, 'name' => 'Main'], ['id' => 51, 'name' => 'War fund']],
                ]],
            ],
            'errors' => [
                '403' => 'Your nation is not in the alliance.',
                '422' => 'The search text is missing or shorter than 2 characters, or `limit` is above 25.',
            ],
            'notes' => [
                'Frozen accounts are left out, so a member can appear with an empty `accounts` list.',
                'Your own nation can appear in the results. Sending to one of your own accounts is an instant transfer, not a member transfer.',
            ],
        ],
        'api.v1.member-transfers.accept' => [
            'summary' => 'Accept a transfer sent to you',
            'description' => 'Puts the held resources into the destination account and marks the transfer accepted.',
            'path' => $transferId,
            'response' => ['data' => [...$transfer, 'status' => 'accepted', 'accepted_at' => '2026-12-17T14:10:42+00:00']],
            'response_status' => 200,
            'errors' => [
                '404' => 'The transfer does not exist or you are neither its sender nor its recipient.',
                '422' => 'The transfer is no longer pending, you are its sender rather than its recipient, or your destination account is frozen.',
            ],
            'notes' => ['Accepting adds a `member_transfer` row to the transactions of both accounts.'],
        ],
        'api.v1.member-transfers.decline' => [
            'summary' => 'Decline a transfer sent to you',
            'description' => 'Returns the held resources to the sender\'s account and marks the transfer declined.',
            'path' => $transferId,
            'response' => ['data' => [...$transfer, 'status' => 'declined', 'declined_at' => '2026-12-17T14:10:42+00:00']],
            'response_status' => 200,
            'errors' => [
                '404' => 'The transfer does not exist or you are neither its sender nor its recipient.',
                '422' => 'The transfer is no longer pending, or you are its sender rather than its recipient.',
            ],
        ],
        'api.v1.member-transfers.cancel' => [
            'summary' => 'Cancel a transfer you sent',
            'description' => 'Returns the held resources to your account and marks the transfer canceled. Only possible while the recipient has not answered.',
            'path' => $transferId,
            'response' => ['data' => [...$transfer, 'direction' => 'outgoing', 'status' => 'canceled', 'canceled_at' => '2026-12-17T14:10:42+00:00']],
            'response_status' => 200,
            'errors' => [
                '404' => 'The transfer does not exist or you are neither its sender nor its recipient.',
                '422' => 'The transfer is no longer pending, or you are its recipient rather than its sender.',
            ],
        ],
    ],
];
