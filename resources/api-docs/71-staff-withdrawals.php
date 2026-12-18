<?php

return (static function (): array {
    $zero = ['coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0, 'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 0, 'aluminum' => 0, 'food' => 0];

    $withdrawal = [
        'id' => 9041,
        'type' => 'withdrawal',
        'state' => 'awaiting_approval',
        'nation_id' => 123456,
        'nation' => ['id' => 123456, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
        'from_account_id' => 12,
        'from_account' => ['id' => 12, 'name' => 'Primary', 'nation_id' => 123456],
        'to_account_id' => null,
        'resources' => ['money' => 75000000, ...$zero],
        'note' => 'Member withdrawal',
        'is_pending' => true,
        'requires_admin_approval' => true,
        'pending_reason' => 'Exceeds the daily money limit',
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
        'created_at' => '2026-12-17T13:40:00+00:00',
    ];

    $ambiguous = [
        ...$withdrawal,
        'state' => 'needs_reconciliation',
        'approved_at' => '2026-12-17T13:45:00+00:00',
        'approved_by' => 7,
        'bank_attempt' => [
            'status' => 'needs_reconciliation',
            'count' => 1,
            'attempted_at' => '2026-12-17T13:45:04+00:00',
            'correlation_id' => 'NXS-WD-9041',
            'processing_since' => null,
        ],
        'requires_reconciliation' => true,
    ];

    $withdrawalPath = ['transaction' => ['type' => 'integer', 'description' => 'Transaction ID of the withdrawal.', 'example' => 9041]];
    $selfRestricted = 'The withdrawal belongs to your own nation and you do not hold `bypass-self-restrictions`.';

    return [
        'key' => 'staff-withdrawals',
        'title' => 'Withdrawals',
        'audience' => 'staff',
        'order' => 71,
        'summary' => 'Review member withdrawals: approve or deny the ones held for review, refund ones that never left the bank and reconcile sends whose outcome is unknown.',
        'endpoints' => [
            'api.v1.staff.withdrawals.index' => [
                'summary' => 'List withdrawals',
                'description' => 'Withdrawals from member accounts to nations. Use `status=pending` for the approval queue and `status=reconciliation` for sends whose outcome is unknown; both are ordered oldest first. Without a filter every withdrawal is returned, newest first.',
                'query' => [
                    'status' => ['type' => 'string', 'description' => 'Which withdrawals to return.', 'enum' => ['all', 'pending', 'reconciliation'], 'default' => 'all'],
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [[...$withdrawal, 'from_account' => ['id' => 12, 'name' => 'Primary', 'nation_id' => 123456]]],
                    'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1],
                ],
                'errors' => ['422' => '`status` is not one of the listed values.'],
                'notes' => [
                    'As on the website, the approval and reconciliation queues are only for staff who hold `manage-accounts`. `view-accounts` alone is not enough.',
                    '`state` tells you what can be done next: `awaiting_approval` (approve or deny), `queued` or `sending` (the bank send is under way), `needs_reconciliation` (reconcile), `sent`, `denied`, `refunded`, `closed`.',
                    'The resources left the member\'s account when the withdrawal was requested. Denying or refunding puts them back.',
                ],
            ],
            'api.v1.staff.withdrawals.approve' => [
                'summary' => 'Approve a withdrawal',
                'description' => 'Approves a withdrawal that was held for review and queues the bank send to the member\'s nation. The response comes back before the game confirms the send; read the withdrawal again to see whether it reached `sent`.',
                'path' => $withdrawalPath,
                'response_status' => 200,
                'response' => ['data' => [
                    'message' => 'Withdrawal approved and queued for processing.',
                    'transaction' => [...$withdrawal, 'state' => 'queued', 'requires_admin_approval' => false, 'approved_at' => '2026-12-17T13:45:00+00:00', 'approved_by' => 7],
                ]],
                'errors' => [
                    '403' => $selfRestricted,
                    '422' => '`not_pending`: the withdrawal was already approved or denied. `reconciliation_required`: a send was already attempted and its outcome is unknown, so it must be reconciled instead.',
                ],
            ],
            'api.v1.staff.withdrawals.deny' => [
                'summary' => 'Deny a withdrawal',
                'description' => 'Denies a withdrawal that was held for review, returns the resources to the member\'s account and sends the member an in-game message with the reason.',
                'path' => $withdrawalPath,
                'body' => [
                    'reason' => ['type' => 'string', 'required' => true, 'description' => 'Why the withdrawal is denied, up to 500 characters. The member sees it.', 'example' => 'Over the weekly limit. Ask again on Monday.'],
                ],
                'response_status' => 200,
                'response' => ['data' => [
                    'message' => 'Withdrawal request denied and funds returned to the account.',
                    'transaction' => [
                        ...$withdrawal,
                        'state' => 'denied',
                        'is_pending' => false,
                        'requires_admin_approval' => false,
                        'denied_at' => '2026-12-17T13:45:00+00:00',
                        'denied_by' => 7,
                        'denial_reason' => 'Over the weekly limit. Ask again on Monday.',
                    ],
                ]],
                'errors' => [
                    '403' => $selfRestricted,
                    '422' => 'The reason is missing, or `not_pending` / `reconciliation_required` as for approving.',
                ],
                'notes' => ['Denying is not a dangerous endpoint because it stops a payout. The `staff-finance:write` scope is enough.'],
            ],
            'api.v1.staff.withdrawals.reconcile' => [
                'summary' => 'Reconcile a withdrawal with an unknown outcome',
                'description' => 'Resolves a withdrawal in the `needs_reconciliation` state, where the game did not confirm whether the bank send happened. Look at the alliance bank history in the game first, then record what you found: either the send happened (give the bank record ID) or it did not (the resources go back to the member\'s account).',
                'path' => $withdrawalPath,
                'body' => [
                    'resolution' => ['type' => 'string', 'required' => true, 'description' => '`confirmed_sent` when the bank history shows the transfer, `confirmed_not_sent` when it does not.', 'enum' => ['confirmed_sent', 'confirmed_not_sent'], 'example' => 'confirmed_sent'],
                    'evidence' => ['type' => 'string', 'required' => true, 'description' => 'What you checked, 20 to 2000 characters. Stored with the withdrawal and in the audit log.', 'example' => 'Alliance bank record 876543 matches the correlation ID NXS-WD-9041 and every amount.'],
                    'bank_record_id' => ['type' => 'integer', 'description' => 'The Politics & War bank record ID of the transfer. Required for `confirmed_sent`. Each record can be assigned to one withdrawal only.', 'example' => 876543],
                    'legacy_refund_credit_status' => ['type' => 'string', 'description' => 'Only for withdrawals with `legacy_refund_credit_status_required: true`: whether an old automatic refund actually reached the account.', 'enum' => ['confirmed_applied', 'confirmed_not_applied']],
                ],
                'response_status' => 200,
                'response' => ['data' => [
                    'message' => 'Withdrawal reconciled as sent using the supplied Politics & War bank record.',
                    'transaction' => [
                        ...$ambiguous,
                        'state' => 'sent',
                        'is_pending' => false,
                        'requires_admin_approval' => false,
                        'sent_at' => '2026-12-17T13:45:04+00:00',
                        'bank_record_id' => 876543,
                        'bank_attempt' => [...$ambiguous['bank_attempt'], 'status' => 'reconciled_sent'],
                        'requires_reconciliation' => false,
                    ],
                ]],
                'errors' => [
                    '403' => 'You need both `manage-accounts` and `view-diagnostic-info`. Also returned when the withdrawal belongs to your own nation and you do not hold `bypass-self-restrictions`, or when the transaction is not a withdrawal to a nation.',
                    '422' => 'The evidence is too short, the bank record ID is missing or already assigned (`duplicate_bank_record`), the source account no longer exists (`account_missing`), or the withdrawal no longer needs reconciliation (`not_pending`).',
                ],
                'notes' => [
                    'This endpoint needs **both** listed permissions, not one of them.',
                    '`confirmed_not_sent` credits the account through a manual adjustment, so it shows up in `GET /admin/accounts/{account}/adjustments`.',
                    'A withdrawal in this state cannot be approved, denied or refunded. Reconciling is the only way out.',
                ],
            ],
            'api.v1.staff.transactions.refund' => [
                'summary' => 'Refund a withdrawal that was not sent',
                'description' => 'Returns a withdrawal to the account it came from and closes it. Only works while nothing has been sent: the withdrawal must not be processing, sent, denied, refunded or awaiting reconciliation.',
                'path' => $withdrawalPath,
                'response_status' => 200,
                'response' => ['data' => [
                    'message' => 'Refund successful.',
                    'transaction' => [...$withdrawal, 'state' => 'refunded', 'is_pending' => false, 'refunded_at' => '2026-12-17T13:45:00+00:00'],
                ]],
                'errors' => [
                    '403' => 'The transaction is not a withdrawal to a nation, it was denied, or it belongs to your own nation and you do not hold `bypass-self-restrictions`.',
                    '422' => '`already_refunded`, `already_processing` (a bank send is under way or finished), `reconciliation_required` or `account_missing`.',
                ],
                'notes' => ['The refund is recorded as a manual adjustment on the account with the note "Refund for Transaction #ID".'],
            ],
            'api.v1.staff.transactions.unstuck-refund' => [
                'summary' => 'Unstick and refund a withdrawal',
                'description' => 'For a withdrawal that has been pending for a long time without being sent, as listed in `stuck_withdrawals` on the account. Marks it resolved and returns the resources to the account.',
                'path' => $withdrawalPath,
                'response_status' => 200,
                'response' => ['data' => [
                    'message' => 'Transaction unstuck and refunded successfully.',
                    'transaction' => [...$withdrawal, 'state' => 'refunded', 'is_pending' => false, 'refunded_at' => '2026-12-17T13:45:00+00:00'],
                ]],
                'errors' => [
                    '403' => 'The transaction is not a withdrawal to a nation, it was already sent, or it belongs to your own nation and you do not hold `bypass-self-restrictions`.',
                    '422' => '`already_refunded`, `already_denied`, `already_sent`, `already_processing`, `reconciliation_required` or `account_missing`.',
                ],
                'notes' => ['The refund is recorded as a manual adjustment on the account with the note "Unstuck refund for Transaction #ID".'],
            ],
        ],
    ];
})();
