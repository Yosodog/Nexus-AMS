<?php

$paginationMeta = ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 2, 'total' => 2];
$paginationLinks = ['first' => '…/loans?page=1', 'last' => '…/loans?page=1', 'prev' => null, 'next' => null];

$pendingLoan = [
    'id' => 58,
    'status' => 'pending',
    'is_active' => false,
    'amount' => 5000000,
    'interest_rate' => null,
    'term_weeks' => 12,
    'remaining_balance' => 5000000,
    'scheduled_weekly_payment' => 0,
    'past_due_amount' => 0,
    'accrued_interest_due' => 0,
    'account_id' => 12,
    'account' => ['id' => 12, 'name' => 'Primary'],
    'approved_at' => null,
    'next_due_date' => null,
    'created_at' => '2026-12-17T14:03:11+00:00',
    'updated_at' => '2026-12-17T14:03:11+00:00',
    'payment_summary' => null,
];

$activeLoan = [
    'id' => 41,
    'status' => 'approved',
    'is_active' => true,
    'amount' => 10000000,
    'interest_rate' => 1.5,
    'term_weeks' => 10,
    'remaining_balance' => 8065000,
    'scheduled_weekly_payment' => 1084341.8,
    'past_due_amount' => 0,
    'accrued_interest_due' => 0,
    'account_id' => 12,
    'account' => ['id' => 12, 'name' => 'Primary'],
    'approved_at' => '2026-12-03T09:15:00+00:00',
    'next_due_date' => '2026-12-24T09:15:00+00:00',
    'created_at' => '2026-12-02T20:41:37+00:00',
    'updated_at' => '2026-12-17T08:00:04+00:00',
    'payment_summary' => [
        'next_payment_due' => 0,
        'next_payment_preview' => [
            'amount' => 1084341.8,
            'interest' => 0,
            'principal' => 1084341.8,
            'remaining_after' => 6980658.2,
            'accrued_interest_after' => 0,
        ],
        'paid_this_cycle' => 0,
        'remaining_to_scheduled' => 1084341.8,
        'cycle_start' => '2026-12-17',
        'cycle_end' => '2026-12-24',
        'interest_due_now' => 0,
        'total_owed_now' => 8065000,
    ],
];

$payment = [
    'id' => 301,
    'loan_id' => 41,
    'amount' => 1084341.8,
    'principal_paid' => 934341.8,
    'interest_paid' => 150000,
    'account_id' => 12,
    'account' => ['id' => 12, 'name' => 'Primary'],
    'paid_at' => '2026-12-10T08:00:03+00:00',
];

$loanDetail = [
    ...$activeLoan,
    'amortization_schedule' => [
        ['week' => 1, 'due_date' => '2026-12-10', 'opening_balance' => 10000000, 'payment' => 1084341.8, 'interest' => 150000, 'principal' => 934341.8, 'closing_balance' => 9065658.2],
        ['week' => 2, 'due_date' => '2026-12-17', 'opening_balance' => 9065658.2, 'payment' => 1084341.8, 'interest' => 135984.87, 'principal' => 948356.93, 'closing_balance' => 8117301.27],
    ],
    'payments' => [$payment],
];

$loanId = ['loan' => ['type' => 'integer', 'description' => 'ID of one of your loans, from `GET /loans`.', 'example' => 41]];

return [
    'key' => 'loans',
    'title' => 'Loans',
    'audience' => 'member',
    'order' => 20,
    'summary' => 'Your loans from the alliance: applications, what you owe, the payment schedule and repayments. A loan starts as a pending application; staff approve it with an interest rate, and the money lands in the account you chose.',
    'endpoints' => [
        'api.v1.loans.index' => [
            'summary' => 'List your loans',
            'description' => 'Every loan your nation has applied for, newest first: pending applications, loans you are repaying, and denied or fully paid ones. A loan you are repaying (`is_active: true`) carries `payment_summary`, the same figures the loans page shows. For other loans `payment_summary` is `null`.',
            'query' => [
                'status' => [
                    'type' => 'string',
                    'description' => 'Only return loans in this state. `active` means approved or missed with a balance left.',
                    'enum' => ['active', 'pending', 'approved', 'denied', 'paid', 'missed'],
                ],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Loans per page, at most 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$pendingLoan, $activeLoan],
                'links' => $paginationLinks,
                'meta' => [
                    ...$paginationMeta,
                    'applications_open' => true,
                    'payments_enabled' => true,
                    'payments_paused_at' => null,
                ],
            ],
            'errors' => [
                '403' => 'Your account is not linked to a synced nation.',
                '422' => '`status` is not one of the listed values.',
            ],
            'notes' => [
                '`interest_rate` is a percentage charged per week on the remaining balance. It is `null` until staff approve the loan.',
                '`status` is `pending`, `approved`, `missed` (a scheduled payment is past due), `denied` or `paid`.',
                '`payment_summary.next_payment_due` is what is overdue right now, and 0 when you are on schedule. `next_payment_preview` shows how your next payment would split between interest and principal. `total_owed_now` is the amount that pays the loan off today.',
                '`meta.applications_open` tells you whether `POST /loans/applications` is accepting applications. While `meta.payments_enabled` is false the alliance has paused loan payments: nothing falls due and no interest accrues, but you can still pay early.',
                '`cycle_start` and `cycle_end` are dates (`YYYY-MM-DD`) in UTC.',
            ],
        ],
        'api.v1.loans.show' => [
            'summary' => 'Get one loan',
            'description' => 'One of your loans with every payment made toward it, newest first. While the loan is being repaid it also carries `payment_summary` and `amortization_schedule`, the week-by-week plan from the approved amount, rate and term.',
            'path' => $loanId,
            'response' => ['data' => $loanDetail],
            'errors' => [
                '404' => 'No loan with this ID belongs to your nation.',
            ],
            'notes' => [
                '`amortization_schedule` is the original plan, not a record of what was paid: it is empty for loans that are pending, denied or fully paid. Use `payments` for what actually happened.',
                'Scheduled payments are taken automatically each week from the loan\'s account, or from another of your accounts when that one is short. Those appear in `payments` too.',
            ],
        ],
        'api.v1.loans.applications.store' => [
            'summary' => 'Apply for a loan',
            'description' => 'Submits a loan application for staff to review. Nothing is paid out yet: when staff approve it, the approved amount is deposited into the account you name here and weekly payments start.',
            'body' => [
                'amount' => ['type' => 'number', 'required' => true, 'description' => 'How much money you are asking for. At least 100000.', 'example' => 5000000],
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your accounts. The loan is paid into it and scheduled payments are taken from it.', 'example' => 12],
                'term_weeks' => ['type' => 'integer', 'required' => true, 'description' => 'How many weeks you want to repay over, 1 to 52.', 'example' => 12],
            ],
            'response' => ['data' => $pendingLoan],
            'errors' => [
                '422' => 'Loan applications are closed (`code: request_rejected`), you already have a pending application, the account is not yours, your nation is not a full member of the alliance (applicants cannot borrow), or a field is invalid.',
                '404' => 'The account was deleted.',
            ],
            'notes' => [
                'You can have one pending application at a time. Wait for a decision before applying again.',
                'Staff may approve a smaller amount or a different term than you asked for; read the loan again after approval.',
            ],
        ],
        'api.v1.loans.payments.store' => [
            'summary' => 'Make a loan payment',
            'description' => 'Pays money from one of your accounts toward one of your loans. Interest that is due is paid first, the rest reduces the balance. You may pay more than the scheduled amount, up to the full amount owed, at any time.',
            'path' => $loanId,
            'body' => [
                'account_id' => ['type' => 'integer', 'required' => true, 'description' => 'One of your accounts to take the money from. It does not have to be the loan\'s own account.', 'example' => 12],
                'amount' => ['type' => 'number', 'required' => true, 'description' => 'Money to pay, at least 0.01. Rounded to 2 decimal places.', 'example' => 1084341.8],
            ],
            'response' => [
                'data' => [
                    'payment' => [...$payment, 'id' => 302, 'principal_paid' => 1084341.8, 'interest_paid' => 0, 'paid_at' => '2026-12-17T14:03:11+00:00'],
                    'loan' => [
                        ...$loanDetail,
                        'remaining_balance' => 6980658.2,
                        'payment_summary' => [
                            ...$activeLoan['payment_summary'],
                            'paid_this_cycle' => 1084341.8,
                            'remaining_to_scheduled' => 0,
                            'total_owed_now' => 6980658.2,
                        ],
                    ],
                ],
            ],
            'errors' => [
                '404' => 'No loan with this ID belongs to your nation.',
                '422' => 'The loan is not being repaid (pending, denied or already paid), the amount is more than what is owed, the account is not yours, the account is frozen, or it does not hold enough money.',
            ],
            'notes' => [
                'A payment that clears the balance and any interest due marks the loan `paid`.',
                'Paying during a week counts toward that week\'s scheduled payment, so the automatic payment takes only what is still missing.',
            ],
        ],
    ],
];
