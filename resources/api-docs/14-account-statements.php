<?php

$zero = [
    'money' => 0, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
    'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0,
];

$export = [
    'id' => '0d6c8f0e-5a36-4f0b-9c1c-2f6a2a3f9b11',
    'account_id' => 12,
    'status' => 'pending',
    'filters' => ['from' => '2026-09-18', 'to' => '2026-12-17', 'type' => null, 'status' => null],
    'row_count' => null,
    'failure_message' => null,
    'download_available' => false,
    'download_url' => null,
    'created_at' => '2026-12-17T14:03:11+00:00',
    'started_at' => null,
    'completed_at' => null,
    'failed_at' => null,
    'expires_at' => null,
];

$filters = [
    'from' => ['type' => 'date', 'description' => 'First day to include, as YYYY-MM-DD. Defaults to 90 days ago.', 'example' => '2026-09-18'],
    'to' => ['type' => 'date', 'description' => 'Last day to include, as YYYY-MM-DD. Defaults to today.', 'example' => '2026-12-17'],
    'type' => [
        'type' => 'string',
        'description' => 'Only rows of this kind.',
        'enum' => ['deposit', 'withdrawal', 'transfer', 'member_transfer', 'payroll', 'manual_adjustment', 'direct_deposit', 'mmr_purchase', 'growth_circle'],
    ],
    'status' => [
        'type' => 'string',
        'description' => 'Only rows in this state.',
        'enum' => ['completed', 'pending', 'denied', 'refunded', 'failed', 'needs_reconciliation'],
    ],
];

$exportId = ['statementExport' => ['type' => 'string', 'description' => 'The export\'s `id` (a UUID) as returned when it was created.', 'example' => '0d6c8f0e-5a36-4f0b-9c1c-2f6a2a3f9b11']];

return [
    'key' => 'account-statements',
    'title' => 'Account statements',
    'audience' => 'member',
    'order' => 14,
    'summary' => 'The complete history of one account from every source (bank transactions, staff adjustments, direct deposit, MMR purchases and growth circle payouts), as filterable JSON or as a CSV export.',
    'endpoints' => [
        'api.v1.account-statements.index' => [
            'summary' => 'Read an account statement',
            'description' => 'Every movement on one of your accounts in a date range, newest first.',
            'query' => [
                'account_id' => ['type' => 'integer', 'description' => 'Which of your accounts. Defaults to your first account by name.', 'example' => 12],
                ...$filters,
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [
                    [
                        'occurred_at' => '2026-12-17T14:03:11+00:00',
                        'type' => 'withdrawal',
                        'type_label' => 'Withdrawal',
                        'status' => 'pending',
                        'status_label' => 'Pending',
                        'direction' => 'outgoing',
                        'reference_id' => 'NXS-WD-9002',
                        'source_record_id' => 'transaction:9002',
                        'description' => 'Withdraw from Primary',
                        'resources' => [...$zero, 'money' => -500000, 'food' => -2000],
                    ],
                    [
                        'occurred_at' => '2026-12-16T09:00:02+00:00',
                        'type' => 'direct_deposit',
                        'type_label' => 'Direct Deposit',
                        'status' => 'completed',
                        'status_label' => 'Completed',
                        'direction' => 'incoming',
                        'reference_id' => 'BANK-88231',
                        'source_record_id' => 'direct_deposit:4410',
                        'description' => null,
                        'resources' => [...$zero, 'money' => 1250000.75, 'steel' => 120],
                    ],
                ],
                'links' => ['first' => '…?page=1', 'last' => '…?page=3', 'prev' => null, 'next' => '…?page=2'],
                'meta' => [
                    'current_page' => 1,
                    'from' => 1,
                    'last_page' => 3,
                    'per_page' => 25,
                    'to' => 25,
                    'total' => 61,
                    'account' => ['id' => 12, 'name' => 'Primary'],
                    'filters' => ['from' => '2026-09-18', 'to' => '2026-12-17', 'type' => null, 'status' => null],
                ],
            ],
            'errors' => [
                '404' => '`account_id` is not one of your accounts. With `code: no_accounts`, you have no accounts at all.',
                '422' => 'A date is not YYYY-MM-DD, `from` is after `to`, or `type` or `status` is not one of the listed values.',
            ],
            'notes' => [
                'Amounts are signed: positive came into the account, negative left it. `direction` is `incoming`, `outgoing` or `adjustment` (staff adjustments and MMR purchases, which can go either way).',
                '`meta.account` and `meta.filters` show which account and which dates were actually used after defaults were applied.',
                'Dates are whole days in the site\'s time zone; `occurred_at` is in UTC.',
                '`source_record_id` is unique per row and stable, so it is the right key for de-duplicating when you sync. `reference_id` is what staff will recognise if you ask about a row.',
            ],
        ],
        'api.v1.account-statements.exports.store' => [
            'summary' => 'Request a CSV export',
            'description' => 'Starts preparing a CSV file of a statement in the background and returns the export. Poll `GET /account-statements/exports/{statementExport}` until `download_available` is true, then download it.',
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'Which of your accounts to export.', 'example' => 12],
                ...$filters,
            ],
            'response' => ['data' => $export, 'meta' => ['created' => true]],
            'errors' => [
                '404' => '`account_id` is not one of your accounts.',
                '422' => '`account_id` is missing, a date is not YYYY-MM-DD, `from` is after `to`, or `type` or `status` is not one of the listed values.',
                '429' => 'More than 5 export requests in a minute.',
            ],
            'notes' => [
                'Asking again for the same account and filters while that export is still being prepared returns the existing export with status 200 and `meta.created: false` instead of starting another.',
                'Unlike the website, which sends small statements straight to the browser, the API always prepares the file in the background, so the answer is always this JSON.',
            ],
        ],
        'api.v1.account-statements.exports.show' => [
            'summary' => 'Check an export',
            'description' => 'Returns the current state of one of your exports.',
            'path' => $exportId,
            'response' => [
                'data' => [
                    ...$export,
                    'status' => 'completed',
                    'row_count' => 61,
                    'download_available' => true,
                    'download_url' => 'https://your-nexus.example/api/v1/account-statements/exports/0d6c8f0e-5a36-4f0b-9c1c-2f6a2a3f9b11/download',
                    'started_at' => '2026-12-17T14:03:12+00:00',
                    'completed_at' => '2026-12-17T14:03:14+00:00',
                    'expires_at' => '2026-12-18T14:03:14+00:00',
                ],
            ],
            'errors' => ['404' => 'The export does not exist or is not yours.'],
            'notes' => [
                '`status` moves from `pending` to `processing` to `completed`. It becomes `failed` (with `failure_message`) if the file could not be prepared, and `expired` once `expires_at` has passed.',
                'A finished file is kept for a limited time, 24 hours unless the site is configured otherwise. After that, request a new export.',
            ],
        ],
        'api.v1.account-statements.exports.download' => [
            'summary' => 'Download an export',
            'description' => 'Returns the finished CSV file itself, not JSON. Send the same Authorization header as for every other request.',
            'path' => $exportId,
            'errors' => [
                '404' => 'The export does not exist or is not yours.',
                '409' => 'The export is not finished yet. Check its status first.',
                '410' => 'The export has expired or its file is gone. Request a new one.',
            ],
            'notes' => [
                'The body is `text/csv` with a `Content-Disposition` header naming the file. Errors are still JSON.',
                'The first line is the header row: Occurred at, Account ID, Account name, Transaction type, Status, Direction, Reference ID, Source record, Description, then one column per resource from Money to Food. Amounts are signed the same way as in `GET /account-statements`.',
            ],
        ],
    ],
];
