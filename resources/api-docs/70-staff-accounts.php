<?php

return (static function (): array {
    $zero = ['coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0];

    $account = [
        'id' => 12,
        'name' => 'Primary',
        'nation_id' => 123456,
        'frozen' => false,
        'balances' => ['money' => 2500000.5, ...$zero, 'steel' => 1200],
        'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada', 'alliance_id' => 877],
        'owner' => ['id' => 42, 'name' => 'Ada'],
        'created_at' => '2026-01-04T18:22:10+00:00',
        'updated_at' => '2026-12-17T13:58:02+00:00',
    ];

    $transaction = [
        'id' => 9041,
        'type' => 'withdrawal',
        'state' => 'queued',
        'nation_id' => 123456,
        'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
        'from_account_id' => 12,
        'from_account' => ['id' => 12, 'name' => 'Primary', 'nation_id' => 123456],
        'to_account_id' => null,
        'to_account' => null,
        'resources' => ['money' => 500000, ...$zero],
        'note' => 'Member withdrawal',
        'is_pending' => true,
        'requires_admin_approval' => false,
        'pending_reason' => null,
        'approved_at' => null,
        'approved_by' => null,
        'denied_at' => null,
        'denied_by' => null,
        'denial_reason' => null,
        'refunded_at' => null,
        'sent_at' => null,
        'bank_record_id' => null,
        'bank_attempt' => ['status' => null, 'count' => 0, 'attempted_at' => null, 'correlation_id' => null, 'processing_since' => null],
        'requires_reconciliation' => false,
        'legacy_refund_credit_status_required' => false,
        'payroll_grade' => null,
        'created_at' => '2026-12-17T13:40:00+00:00',
    ];

    $adjustment = [
        'id' => 311,
        'account_id' => 12,
        'admin_id' => 7,
        'admin' => ['id' => 7, 'name' => 'Grace'],
        'changes' => ['money' => 250000, ...$zero, 'steel' => -200],
        'note' => 'Correction for a deposit sent to the wrong account',
        'balances_before' => ['money' => 2250000.5, ...$zero, 'steel' => 1400],
        'balances_after' => ['money' => 2500000.5, ...$zero, 'steel' => 1200],
        'created_at' => '2026-12-17T13:58:02+00:00',
    ];

    $transfer = [
        'id' => 77,
        'status' => 'pending',
        'resources' => ['money' => 100000, ...$zero],
        'from_account' => ['id' => 12, 'name' => 'Primary'],
        'to_account' => ['id' => 31, 'name' => 'War chest'],
        'from_nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
        'to_nation' => ['id' => 234567, 'nation_name' => 'Hopper', 'leader_name' => 'Grace'],
        'created_by' => ['id' => 42, 'name' => 'Ada'],
        'accepted_at' => null,
        'declined_at' => null,
        'canceled_at' => null,
        'canceled_by' => null,
        'created_at' => '2026-12-17T12:10:00+00:00',
    ];

    $accountPath = ['account' => ['type' => 'integer', 'description' => 'Account ID.', 'example' => 12]];
    $transferPath = ['memberTransfer' => ['type' => 'integer', 'description' => 'Member transfer ID.', 'example' => 77]];
    $paging = [
        'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
        'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
    ];
    $pageMeta = ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1];

    $amount = static fn (string $resource): array => [
        'type' => 'number',
        'description' => "Amount of {$resource} to add. A negative number subtracts. Leave out to keep it unchanged.",
    ];

    return [
        'key' => 'staff-accounts',
        'title' => 'Member accounts',
        'audience' => 'staff',
        'order' => 70,
        'summary' => 'Read member bank accounts and their history, freeze or unfreeze an account, change a balance by hand and cancel member-to-member transfers.',
        'endpoints' => [
            'api.v1.staff.accounts.index' => [
                'summary' => 'List member accounts',
                'description' => 'Every bank account owned by a nation in your alliance group, ordered by nation. This is the list on the admin accounts dashboard.',
                'query' => $paging,
                'response' => [
                    'data' => [$account],
                    'meta' => [
                        ...$pageMeta,
                        'alliance_liquidity' => [
                            'main_bank' => ['balances' => ['money' => 87654321, ...$zero], 'cached_at' => '2026-12-17T12:00:00+00:00'],
                            'offshores' => [
                                ['id' => 3, 'name' => 'Vault One', 'balances' => ['money' => 912345678, ...$zero], 'cached_at' => '2026-12-17T12:00:00+00:00'],
                            ],
                        ],
                    ],
                ],
                'notes' => [
                    'Either `view-accounts` or `manage-accounts` is enough for this list. Opening one account needs `view-accounts`.',
                    '`meta.alliance_liquidity` (cached main bank and enabled offshore balances) is only present when you also hold `view-offshores` or `view-financial-reports`.',
                    '`owner` is null when no user has linked that nation.',
                ],
            ],
            'api.v1.staff.accounts.show' => [
                'summary' => 'Get one account',
                'description' => 'One account with its nation, its owner and any withdrawals from it that are stuck: still pending and never sent, refunded or denied.',
                'path' => $accountPath,
                'response' => ['data' => [...$account, 'stuck_withdrawals' => [$transaction]]],
                'errors' => ['404' => 'No account with that ID, or it was deleted.'],
                'notes' => [
                    'The IDs in `stuck_withdrawals` are what `POST /admin/transactions/{transaction}/unstuck-refund` expects.',
                    'Each stuck withdrawal has the same fields as a row of `GET /admin/accounts/{account}/transactions`, including the ones that need `manage-accounts`.',
                ],
            ],
            'api.v1.staff.accounts.transactions.index' => [
                'summary' => 'List an account\'s transactions',
                'description' => 'Ledger rows that moved resources into or out of the account, newest first: deposits, withdrawals, transfers and payroll payouts.',
                'path' => $accountPath,
                'query' => $paging,
                'response' => ['data' => [$transaction], 'meta' => $pageMeta],
                'notes' => [
                    '`state` is only set for withdrawals to a nation: `awaiting_approval`, `queued`, `sending`, `sent`, `denied`, `refunded`, `needs_reconciliation` or `closed`. It is null for every other type.',
                    'Manual balance changes are not ledger rows. Read them from `GET /admin/accounts/{account}/adjustments`.',
                    '`approved_by`, `denied_by`, `denial_reason`, `bank_record_id`, `bank_attempt` and `legacy_refund_credit_status_required` are only included when you also hold `manage-accounts`, because the website shows who decided a withdrawal and the bank send details only in the withdrawal queues. With `view-accounts` alone those keys are absent.',
                ],
            ],
            'api.v1.staff.accounts.adjustments.index' => [
                'summary' => 'List an account\'s manual adjustments',
                'description' => 'Balance changes staff made by hand, newest first. Refunds of withdrawals and manual aid payouts are recorded here too.',
                'path' => $accountPath,
                'query' => $paging,
                'response' => ['data' => [$adjustment], 'meta' => $pageMeta],
                'notes' => ['`balances_before` and `balances_after` are null on rows written before balances were recorded.'],
            ],
            'api.v1.staff.accounts.freeze' => [
                'summary' => 'Freeze an account',
                'description' => 'Stops the member from withdrawing or transferring out of the account. Balances are not changed.',
                'path' => $accountPath,
                'response_status' => 200,
                'response' => ['data' => ['changed' => true, 'account' => [...$account, 'frozen' => true]]],
            ],
            'api.v1.staff.accounts.unfreeze' => [
                'summary' => 'Unfreeze an account',
                'path' => $accountPath,
                'response_status' => 200,
                'response' => ['data' => ['changed' => true, 'account' => $account]],
            ],
            'api.v1.staff.accounts.adjustments.store' => [
                'summary' => 'Adjust an account balance',
                'description' => 'Adds to or subtracts from an account balance without moving anything in the game bank. It runs the same validation, bookkeeping and audit logging as the Adjust Balance form on the admin account page: a manual adjustment row with the balances before and after, and an `account_adjusted` audit entry.',
                'path' => $accountPath,
                'body' => [
                    'note' => ['type' => 'string', 'required' => true, 'description' => 'Why the balance is changed, up to 255 characters. Shown in the account history.', 'example' => 'Correction for a deposit sent to the wrong account'],
                    'money' => [...$amount('money'), 'example' => 250000],
                    'coal' => $amount('coal'),
                    'oil' => $amount('oil'),
                    'uranium' => $amount('uranium'),
                    'iron' => $amount('iron'),
                    'bauxite' => $amount('bauxite'),
                    'lead' => $amount('lead'),
                    'gasoline' => $amount('gasoline'),
                    'munitions' => $amount('munitions'),
                    'steel' => [...$amount('steel'), 'example' => -200],
                    'aluminum' => $amount('aluminum'),
                    'food' => $amount('food'),
                ],
                'response' => ['data' => ['replayed' => false, 'adjustment' => $adjustment, 'account' => $account]],
                'errors' => [
                    '403' => 'The account belongs to your own nation and you do not hold `bypass-self-restrictions`.',
                    '422' => 'The note is missing or an amount is not a number.',
                ],
                'notes' => [
                    'Amounts are relative, not the new balance: `{"money": -500}` takes 500 away.',
                    'As on the admin page, there is no upper or lower limit and a balance may go negative. Check the balance first if that matters to you.',
                    'The Idempotency-Key is stored with the adjustment. Repeating the same request (same account, same body, same key) never adjusts twice, even after the 24 hour replay window: you get the first adjustment back with `replayed: true` and status 200.',
                ],
            ],
            'api.v1.staff.member-transfers.show' => [
                'summary' => 'Get a member transfer',
                'description' => 'A transfer one member offered to another member\'s account. The resources left the sender\'s account when it was requested and are held until the recipient accepts or declines.',
                'path' => $transferPath,
                'response' => ['data' => $transfer],
                'notes' => ['`status` is `pending`, `accepted`, `declined` or `canceled`.'],
            ],
            'api.v1.staff.member-transfers.cancel' => [
                'summary' => 'Cancel a member transfer',
                'description' => 'Cancels a pending transfer on the member\'s behalf and returns the held resources to the sender\'s account.',
                'path' => $transferPath,
                'response_status' => 200,
                'response' => ['data' => [...$transfer, 'status' => 'canceled', 'canceled_at' => '2026-12-17T14:02:11+00:00', 'canceled_by' => 7]],
                'errors' => ['422' => 'The transfer is no longer pending.'],
            ],
        ],
    ];
})();
