<?php

$zero = [
    'money' => 0, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
    'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0,
];

$account = [
    'id' => 12,
    'name' => 'Primary',
    'nation_id' => 123456,
    'frozen' => false,
    'balances' => [...$zero, 'money' => 2500000.5, 'steel' => 1200, 'food' => 34000],
    'created_at' => '2026-01-04T18:22:10+00:00',
    'updated_at' => '2026-12-17T13:58:02+00:00',
];

$transaction = [
    'id' => 9001,
    'type' => 'transfer',
    'from_account' => ['id' => 12, 'name' => 'Primary'],
    'to_account' => ['id' => 15, 'name' => 'Savings'],
    'nation_id' => 123456,
    'nation_name' => 'Lovelace',
    'payroll_grade' => null,
    'resources' => [...$zero, 'money' => 500000, 'food' => 2000],
    'note' => null,
    'is_pending' => false,
    'requires_admin_approval' => false,
    'approved_at' => null,
    'denied_at' => null,
    'refunded_at' => null,
    'sent_at' => null,
    'created_at' => '2026-12-17T14:03:11+00:00',
];

$withdrawal = [
    ...$transaction,
    'id' => 9002,
    'type' => 'withdrawal',
    'to_account' => null,
    'note' => 'Withdraw from Primary',
    'is_pending' => true,
];

$memberTransfer = [
    'id' => 77,
    'status' => 'pending',
    'direction' => 'outgoing',
    'from' => [
        'nation_id' => 123456,
        'nation_name' => 'Lovelace',
        'leader_name' => 'Ada',
        'account_id' => 12,
        'account_name' => 'Primary',
    ],
    'to' => [
        'nation_id' => 654321,
        'nation_name' => 'Babbage',
        'leader_name' => 'Charles',
        'account_id' => 48,
        'account_name' => 'Main',
    ],
    'resources' => [...$zero, 'money' => 500000],
    'created_at' => '2026-12-17T14:03:11+00:00',
    'accepted_at' => null,
    'declined_at' => null,
    'canceled_at' => null,
];

$autoWithdrawRule = [
    'enabled' => false,
    'account_id' => 12,
    'account_name' => 'Primary',
    'threshold' => 0,
    'withdraw_amount' => 0,
    'last_withdraw_at' => null,
];

$autoWithdrawResources = ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'];

$autoWithdraw = [
    'feature_enabled' => true,
    'settings' => [
        ...array_fill_keys($autoWithdrawResources, $autoWithdrawRule),
        'food' => [
            'enabled' => true,
            'account_id' => 12,
            'account_name' => 'Primary',
            'threshold' => 5000,
            'withdraw_amount' => 2500,
            'last_withdraw_at' => '2026-12-16T22:55:04+00:00',
        ],
    ],
];

$autoWithdrawBody = array_fill_keys($autoWithdrawResources, [
    'account_id' => 12,
    'threshold' => 0,
    'withdraw_amount' => 0,
    'enabled' => false,
]);
$autoWithdrawBody['food'] = ['account_id' => 12, 'threshold' => 5000, 'withdraw_amount' => 2500, 'enabled' => true];

$resourceAmount = static fn (string $resource): array => [
    'type' => 'number',
    'description' => "Amount of {$resource} to move. At most 2 decimal places. Leave out or send 0 to move none.",
];

return [
    'key' => 'accounts',
    'title' => 'Accounts',
    'audience' => 'member',
    'order' => 10,
    'summary' => 'Your bank accounts with the alliance: balances, the ledger, opening and closing accounts, moving resources between accounts, withdrawing to your nation, deposit codes and auto withdraw.',
    'endpoints' => [
        'api.v1.accounts.index' => [
            'summary' => 'List your accounts (older format)',
            'description' => 'Returns every account of your nation as a plain JSON array with no `data` wrapper. This is the original endpoint and its shape is kept so existing tools keep working. Use it to find account IDs, then `GET /accounts/{account}` for one account in the current format.',
            'response' => [[
                'id' => 12,
                'nation_id' => 123456,
                'name' => 'Primary',
                'money' => '2500000.50',
                'coal' => '0.00',
                'oil' => '0.00',
                'uranium' => '0.00',
                'iron' => '0.00',
                'bauxite' => '0.00',
                'lead' => '0.00',
                'gasoline' => '0.00',
                'munitions' => '0.00',
                'steel' => '1200.00',
                'aluminum' => '0.00',
                'food' => '34000.00',
                'frozen' => 0,
                'created_at' => '2026-01-04T18:22:10.000000Z',
                'updated_at' => '2026-12-17T13:58:02.000000Z',
                'deleted_at' => null,
                'unique_name_key' => 'Primary_123456',
            ]],
            'notes' => [
                'Balances are strings with two decimals here, and `frozen` is 0 or 1. The newer endpoints return numbers and true/false.',
                'There is no pagination: all of your accounts are returned.',
                'Ignore `deleted_at` and `unique_name_key`; they are internal.',
            ],
        ],
        'api.v1.accounts.show' => [
            'summary' => 'Get one account',
            'description' => 'Returns one of your accounts with its current balance of money and every resource.',
            'path' => ['account' => ['type' => 'integer', 'description' => 'ID of one of your accounts.', 'example' => 12]],
            'response' => ['data' => $account],
            'errors' => ['404' => 'The account does not exist, was deleted, or belongs to another nation.'],
            'notes' => ['While `frozen` is true an administrator has locked the account: nothing can be moved out of it or into it, and no deposit code can be created.'],
        ],
        'api.v1.accounts.transactions.index' => [
            'summary' => 'List an account\'s transactions',
            'description' => 'The ledger shown on the account page, newest first: deposits, withdrawals, transfers between your accounts, accepted member transfers and payroll.',
            'path' => ['account' => ['type' => 'integer', 'description' => 'ID of one of your accounts.', 'example' => 12]],
            'query' => [
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, at most 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$transaction],
                'links' => ['first' => '…?page=1', 'last' => '…?page=4', 'prev' => null, 'next' => '…?page=2'],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 4, 'per_page' => 25, 'to' => 25, 'total' => 88],
            ],
            'errors' => ['404' => 'The account does not exist, was deleted, or belongs to another nation.'],
            'notes' => [
                'Amounts in `resources` are always positive. The row is money coming in when `to_account.id` is this account and money going out when `from_account.id` is this account.',
                '`type` is one of `deposit`, `withdrawal`, `transfer`, `member_transfer` or `payroll`. A withdrawal to your nation has `to_account: null`.',
                'A withdrawal is still on its way while `is_pending` is true. `requires_admin_approval: true` means it is waiting for staff. `sent_at` is set once the bank sent it, `denied_at` if staff refused it and `refunded_at` if it was returned to the account.',
                'This list has no filters, as on the website. Manual adjustments by staff, direct deposit, MMR purchases and growth circle payouts are not in it: use `GET /account-statements` for the complete, filterable history.',
                'An account name is `null` when that account has since been deleted.',
            ],
        ],
        'api.v1.accounts.store' => [
            'summary' => 'Create an account',
            'description' => 'Opens a new, empty account for your nation.',
            'body' => [
                'name' => ['type' => 'string', 'required' => true, 'description' => 'Name of the account, up to 255 characters. Must be different from your other open accounts.', 'example' => 'War chest'],
            ],
            'response' => ['data' => [...$account, 'id' => 16, 'name' => 'War chest', 'balances' => $zero, 'created_at' => '2026-12-17T14:03:11+00:00', 'updated_at' => '2026-12-17T14:03:11+00:00']],
            'errors' => ['422' => 'The name is missing, too long, or you already have an account with that name.'],
            'notes' => ['The name of a deleted account can be used again.'],
        ],
        'api.v1.accounts.destroy' => [
            'summary' => 'Delete an account',
            'description' => 'Closes one of your accounts. The account must be completely empty and nothing may be waiting on it.',
            'path' => ['account' => ['type' => 'integer', 'description' => 'ID of one of your accounts.', 'example' => 16]],
            'response' => ['data' => ['id' => 16, 'deleted' => true]],
            'errors' => [
                '404' => 'The account does not exist, was already deleted, or belongs to another nation.',
                '422' => 'The account cannot be deleted yet. The message says why: it is not empty, it is your direct deposit account, or it has a pending or active loan, a pending grant, city grant, war aid, rebuilding or deposit request, a pending withdrawal, a pending member transfer in either direction, or tickets in an open lottery drawing.',
            ],
            'notes' => ['Move the balance to another account first with `POST /accounts/transfers`. Deleting cannot be undone through the API.'],
        ],
        'api.v1.accounts.transfers.store' => [
            'summary' => 'Move resources out of an account',
            'description' => 'One endpoint for three kinds of movement, chosen by `to`: another of your own accounts (instant), another member\'s account (held until they accept), or the word `nation` to withdraw to your nation in the game.',
            'body' => [
                'from' => ['type' => 'integer', 'required' => true, 'description' => 'ID of the account to take the resources from. It must be one of yours.', 'example' => 12],
                'to' => ['type' => 'string', 'required' => true, 'description' => 'Where the resources go: the ID of another account (yours or another alliance member\'s), or the word `nation` to withdraw to your own nation.', 'example' => '15'],
                'money' => ['type' => 'number', 'description' => 'Amount of money to move. At most 2 decimal places. Leave out or send 0 to move none.', 'example' => 500000],
                'coal' => $resourceAmount('coal'),
                'oil' => $resourceAmount('oil'),
                'uranium' => $resourceAmount('uranium'),
                'iron' => $resourceAmount('iron'),
                'bauxite' => $resourceAmount('bauxite'),
                'lead' => $resourceAmount('lead'),
                'gasoline' => $resourceAmount('gasoline'),
                'munitions' => $resourceAmount('munitions'),
                'steel' => $resourceAmount('steel'),
                'aluminum' => $resourceAmount('aluminum'),
                'food' => [...$resourceAmount('food'), 'example' => 2000],
            ],
            'response' => [
                'data' => [
                    'type' => 'account_transfer',
                    'status' => 'completed',
                    'message' => 'Transfer successful!',
                    'transaction' => $transaction,
                    'member_transfer' => null,
                ],
            ],
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '404' => 'The `from` account does not exist or is not yours.',
                '422' => 'Refused. Either a field is invalid (`errors` lists them: no amount above 0, more than the account holds, an unknown field, the same account twice, a recipient outside the alliance) or a rule stopped it and `message` says which: the source or destination account is frozen, your nation is under naval blockade or the blockade could not be checked, you already have a withdrawal in progress, or another transfer of yours is still being processed.',
                '429' => 'More than 2 transfers in a minute for your nation. The limit is shared with the website.',
            ],
            'notes' => [
                '`data.type` tells you what happened. `account_transfer`: moved between your own accounts, `status` is `completed` and `transaction` is the ledger row. `member_transfer`: taken out of your account and held for the other member, `status` is `awaiting_recipient`, `transaction` is null and `member_transfer` describes it; follow it with `GET /member-transfers`. `withdrawal`: taken out of your account and on its way to your nation, with `transaction` as the ledger row.',
                'A withdrawal has `status: processing` when the bank will send it shortly, or `status: awaiting_approval` when it went over the alliance\'s daily withdrawal limits and staff must approve it first. Poll `GET /accounts/{account}/transactions` and watch `is_pending` and `sent_at`.',
                'You can have only one withdrawal in progress at a time. Withdrawals are refused while your nation is blockaded in the game, and also when the game cannot be reached to check: no funds are moved in either case.',
                'Send only `from`, `to` and resource amounts. Any other field is rejected.',
                'Loan repayments are not accepted here (`to: "loan_…"` is refused). Use the loans endpoints.',
                'A retry with the same Idempotency-Key returns the first answer without moving anything again, but it still counts toward the 2 per minute limit.',
                'While Politics & War is unreachable every transfer is refused and nothing moves. Treat any answer that is not 2xx as "nothing moved" and try again later.',
            ],
        ],
        'api.v1.accounts.deposit-requests.store' => [
            'summary' => 'Get a deposit code for an account',
            'description' => 'Creates a deposit request and returns its code. Send resources to the alliance bank in the game with exactly this code as the note, and they are credited to the account. If the account already has a pending request, the same code is returned again.',
            'path' => ['account' => ['type' => 'integer', 'description' => 'ID of one of your accounts.', 'example' => 12]],
            'response' => ['message' => 'Deposit request created.', 'deposit_code' => 'ABC123'],
            'response_status' => 200,
            'errors' => [
                '403' => 'The account belongs to another nation. The body is `{"error": "Unauthorized"}`.',
                '404' => 'The account does not exist or was deleted.',
                '422' => 'The account is frozen, or a code could not be generated. The body is `{"error": "…"}`.',
            ],
            'notes' => [
                'This is an original endpoint: its answer has no `data` wrapper and its errors use an `error` field instead of `message` and `code`.',
                'The code stays the same while the request is pending. `message` reads "You already have a pending deposit request for this account." when an existing code was returned.',
                'A notification with the code is also sent to you on the website.',
            ],
        ],
        'api.v1.accounts.auto-withdraw.show' => [
            'summary' => 'Get your auto withdraw settings',
            'description' => 'Auto withdraw tops up your nation before each turn: when your nation holds less than `threshold` of a resource, up to `withdraw_amount` of it is withdrawn from the chosen account. Returns one rule per resource.',
            'response' => ['data' => $autoWithdraw],
            'notes' => [
                'Every resource except money is listed. A resource you never configured comes back disabled with `account_id: null` and zeros.',
                '`feature_enabled: false` means administrators have paused auto withdraw for everyone: nothing is withdrawn and settings cannot be changed.',
                'Each resource is topped up at most once every 24 hours; `last_withdraw_at` is the last time it happened. Only what the account holds is withdrawn, never more.',
            ],
        ],
        'api.v1.accounts.auto-withdraw.update' => [
            'summary' => 'Replace your auto withdraw settings',
            'description' => 'Saves the rule for every resource at once and returns the new settings. Read the current settings first, change what you need and send the whole set back.',
            'body' => [
                'settings' => [
                    'type' => 'object',
                    'required' => true,
                    'description' => 'One entry per resource (coal, oil, uranium, iron, bauxite, lead, gasoline, munitions, steel, aluminum, food), all eleven required. Each entry has `account_id` (one of your accounts, required), `threshold` (whole number, 0 or more, required), `withdraw_amount` (whole number, 0 or more, required) and `enabled` (true or false, off when left out).',
                    'example' => $autoWithdrawBody,
                ],
            ],
            'response' => ['data' => $autoWithdraw],
            'errors' => [
                '422' => 'A resource is missing, a number is negative or not whole, or an `account_id` is not one of your accounts (`errors` lists the fields). With `code: auto_withdraw_disabled`, administrators have paused auto withdraw and settings are read-only.',
            ],
            'notes' => [
                'This replaces all eleven rules. A resource you leave out is a validation error, not "unchanged".',
                'A frozen account is skipped when auto withdraw runs. Auto withdrawals follow the same rules as manual ones: none while blockaded, one withdrawal in progress at a time, and daily limits may hold one for staff approval.',
            ],
        ],
    ],
];
