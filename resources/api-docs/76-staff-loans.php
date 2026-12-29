<?php

$loan = [
    'id' => 205,
    'status' => 'approved',
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account_id' => 77,
    'amount' => 10000000,
    'interest_rate' => 2.5,
    'term_weeks' => 10,
    'remaining_balance' => 8200000,
    'scheduled_weekly_payment' => 1142587.63,
    'past_due_amount' => 0,
    'accrued_interest_due' => 0,
    'approved_at' => '2026-11-26T14:02:11+00:00',
    'next_due_date' => '2026-12-24T14:02:11+00:00',
    'created_at' => '2026-11-25T20:31:54+00:00',
    'updated_at' => '2026-12-17T14:02:30+00:00',
    'current' => [
        'amount_due' => 0,
        'interest_due' => 0,
        'total_owed' => 8200000,
        'cycle_start' => '2026-12-17',
        'cycle_end' => '2026-12-24',
        'cycle_paid' => 0,
        'cycle_remaining' => 1142587.63,
        'days_to_due' => 7,
    ],
];

$pendingLoan = [
    ...$loan,
    'id' => 231,
    'status' => 'pending',
    'interest_rate' => null,
    'remaining_balance' => 10000000,
    'scheduled_weekly_payment' => 0,
    'approved_at' => null,
    'next_due_date' => null,
];
unset($pendingLoan['current']);

$detail = [
    'payments_enabled' => true,
    'next_minimum_payment' => 0,
    'scheduled_weekly_payment' => 1142587.63,
    'next_payment_preview' => ['amount' => 1142587.63, 'interest' => 0, 'principal' => 1142587.63, 'remaining_after' => 7057412.37, 'accrued_interest_after' => 0],
    'full_payoff_preview' => ['amount' => 8200000, 'interest' => 0, 'principal' => 8200000, 'remaining_after' => 0, 'accrued_interest_after' => 0],
    'cycle' => ['paid_this_cycle' => 0, 'remaining_to_scheduled' => 1142587.63, 'cycle_start' => '2026-12-17', 'cycle_end' => '2026-12-24'],
    'weeks_elapsed' => 3,
    'paid' => ['total' => 2550000, 'principal' => 1800000, 'interest' => 750000],
    'amortization_schedule' => [
        ['week' => 1, 'due_date' => '2026-12-03', 'opening_balance' => 10000000, 'payment' => 1142587.63, 'interest' => 250000, 'principal' => 892587.63, 'closing_balance' => 9107412.37],
    ],
    'payments' => [
        ['id' => 1410, 'amount' => 1142587.63, 'principal_paid' => 892587.63, 'interest_paid' => 250000, 'payment_date' => '2026-12-03T14:05:00+00:00', 'account' => ['id' => 77, 'name' => 'Main']],
    ],
];

$loanPath = ['loan' => ['type' => 'integer', 'description' => 'Loan ID.', 'example' => 205]];

$selfRestriction = 'The loan belongs to your own nation. Another staff member must do this unless you hold `bypass-self-restrictions`.';

$dangerousRefusal = 'Dangerous endpoints are turned off for this site (`code` is `dangerous_endpoints_disabled`), the token lacks the payouts scope (`scope_missing`), or the loan belongs to your own nation: another staff member must do this unless you hold `bypass-self-restrictions`.';

return [
    'key' => 'staff-loans',
    'title' => 'Loans',
    'audience' => 'staff',
    'order' => 76,
    'summary' => 'Review loan applications and service the loans being repaid. Approving a loan deposits the money into the member\'s account straight away. Approving, correcting and marking a loan paid are dangerous endpoints; denying is not.',
    'endpoints' => [
        'api.v1.staff.loans.index' => [
            'summary' => 'List loans',
            'description' => 'Loans in every state, newest first. Use `status=pending` for the review queue and `status=active` for the loans being repaid.',
            'query' => [
                'status' => ['type' => 'string', 'description' => 'Only loans in this state. `active` means approved or missed.', 'enum' => ['active', 'pending', 'approved', 'denied', 'paid', 'missed']],
                'nation_id' => ['type' => 'integer', 'description' => 'Only loans of this nation.'],
                'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$loan, $pendingLoan],
                'links' => ['first' => '...?page=1', 'last' => '...?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 2, 'pending_count' => 1],
            ],
            'errors' => ['422' => 'A filter is invalid, for example an unknown status.'],
            'notes' => [
                '`interest_rate` is the weekly rate in percent. It is null until a loan is approved; for a pending loan `amount` and `term_weeks` are what the member asked for.',
                '`current` is only present for approved and missed loans. It holds what the loan owes today: `amount_due` is the minimum payment due now, `total_owed` is what would pay the loan off, and `days_to_due` is negative when the payment is late.',
                '`missed` means a scheduled payment is past due.',
            ],
        ],
        'api.v1.staff.loans.show' => [
            'summary' => 'Get one loan',
            'description' => 'One loan with its repayment schedule, payment history and payoff figures.',
            'path' => $loanPath,
            'response' => ['data' => [...$loan, 'detail' => $detail]],
            'errors' => ['404' => 'No loan has this ID.'],
            'notes' => [
                '`detail.amortization_schedule` is the planned schedule from the approved terms, one row per week. Real payments are in `detail.payments`.',
                '`detail.payments_enabled` is false while an administrator has paused loan repayments; nothing is due while paused.',
            ],
        ],
        'api.v1.staff.loans.approve' => [
            'summary' => 'Approve a loan',
            'description' => 'Approves a pending loan with the terms you choose and deposits the amount into the account the member picked. The first payment is due seven days later. The member is notified.',
            'path' => $loanPath,
            'body' => [
                'amount' => ['type' => 'number', 'required' => true, 'description' => 'Amount to lend, with at most two decimals. More than 0 and not more than the member requested.', 'example' => 10000000],
                'interest_rate' => ['type' => 'number', 'required' => true, 'description' => 'Weekly interest in percent, from 0 to 100, with at most two decimals.', 'example' => 2.5],
                'term_weeks' => ['type' => 'integer', 'required' => true, 'description' => 'Number of weekly payments, from 1 to 52.', 'example' => 10],
            ],
            'response' => ['data' => [...$loan, 'remaining_balance' => 10000000, 'detail' => [...$detail, 'weeks_elapsed' => 0, 'paid' => ['total' => 0, 'principal' => 0, 'interest' => 0], 'payments' => []]]],
            'response_status' => 200,
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '403' => $dangerousRefusal,
                '404' => 'No loan has this ID.',
                '422' => 'A term is invalid, the loan is not pending, the chosen account no longer belongs to the nation, or the nation is no longer an eligible alliance member. `errors` says which.',
            ],
            'notes' => [
                'The money moves immediately and cannot be undone through the API.',
                'Membership is checked live against Politics & War before paying.',
                'A second approval of the same loan is refused and pays nothing. Reuse the same Idempotency-Key when you retry after a timeout so you get the first answer back.',
            ],
        ],
        'api.v1.staff.loans.deny' => [
            'summary' => 'Deny a loan',
            'description' => 'Denies a pending loan application. Nothing is paid and the member is notified.',
            'path' => $loanPath,
            'response' => ['data' => [...$pendingLoan, 'status' => 'denied', 'detail' => [...$detail, 'weeks_elapsed' => 0, 'paid' => ['total' => 0, 'principal' => 0, 'interest' => 0], 'payments' => []]]],
            'response_status' => 200,
            'errors' => [
                '403' => $selfRestriction,
                '404' => 'No loan has this ID.',
                '422' => 'The loan is not pending.',
            ],
        ],
        'api.v1.staff.loans.update' => [
            'summary' => 'Correct a loan',
            'description' => 'Replaces the terms and balance of a loan that has no payments yet. The scheduled weekly payment is worked out again from the new terms.',
            'path' => $loanPath,
            'body' => [
                'amount' => ['type' => 'number', 'required' => true, 'description' => 'Loan principal, more than 0, with at most two decimals.', 'example' => 10000000],
                'interest_rate' => ['type' => 'number', 'required' => true, 'description' => 'Weekly interest in percent, from 0 to 100, with at most two decimals.', 'example' => 2.5],
                'term_weeks' => ['type' => 'integer', 'required' => true, 'description' => 'Number of weekly payments, from 1 to 52.', 'example' => 10],
                'next_due_date' => ['type' => 'string', 'required' => true, 'description' => 'When the next payment is due, as a date after today.', 'example' => '2026-12-31'],
                'remaining_balance' => ['type' => 'number', 'required' => true, 'description' => 'Principal still owed, from 0 up to `amount`, with at most two decimals.', 'example' => 8200000],
            ],
            'response' => ['data' => [...$loan, 'detail' => $detail]],
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '403' => $dangerousRefusal,
                '404' => 'No loan has this ID.',
                '422' => 'A field is invalid, or the loan already has payments. A loan with payment history cannot be edited: mark it paid and issue a replacement instead.',
            ],
            'notes' => [
                'No money moves, but this changes what the member owes, so it is a dangerous endpoint.',
                'Reuse the same Idempotency-Key when you retry after a timeout so you get the first answer back.',
            ],
        ],
        'api.v1.staff.loans.mark-paid' => [
            'summary' => 'Mark a loan as paid',
            'description' => 'Closes an approved or missed loan: the balance, past-due amount and interest due all become 0 and the member is notified.',
            'path' => $loanPath,
            'response' => ['data' => [...$pendingLoan, 'status' => 'paid', 'interest_rate' => 2.5, 'remaining_balance' => 0, 'approved_at' => '2026-11-26T14:02:11+00:00', 'detail' => $detail]],
            'response_status' => 200,
            'errors' => [
                '400' => 'The Idempotency-Key header is missing.',
                '403' => $dangerousRefusal,
                '404' => 'No loan has this ID.',
                '422' => 'The loan is already paid (`code` is `already_paid`) or is not being repaid, for example still pending or denied.',
            ],
            'notes' => ['No money is taken from the member. Whatever was still owed is written off, so this is a dangerous endpoint, and it cannot be undone through the API.'],
        ],
    ],
];
