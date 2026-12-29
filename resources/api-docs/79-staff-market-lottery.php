<?php

$marketResource = [
    'id' => 9,
    'resource' => 'steel',
    'is_enabled' => true,
    'adjustment_percent' => -5,
    'buy_cap_remaining' => 250000,
    'base_price' => 4100,
    'final_price' => 3895,
];

$transaction = [
    'id' => 620,
    'resource' => 'steel',
    'amount' => 1500,
    'adjustment_percent' => -5,
    'final_price' => 3895,
    'money_paid' => 5842500,
    'seller' => ['id' => 42, 'name' => 'Ada'],
    'nation_id' => 123456,
    'nation' => ['id' => 123456, 'leader_name' => 'Ada', 'nation_name' => 'Lovelace'],
    'account' => ['id' => 77, 'name' => 'Main'],
    'created_at' => '2026-12-17T11:48:20+00:00',
];

$dangerousRefusal = 'Dangerous endpoints are turned off for this site (`code` is `dangerous_endpoints_disabled`) or the token lacks the payouts scope (`scope_missing`).';

$resourcePath = ['marketResource' => ['type' => 'integer', 'description' => 'Market resource ID, the `id` from the market overview. It is not the resource name.', 'example' => 9]];

return [
    'key' => 'staff-market-lottery',
    'title' => 'Alliance market and lottery',
    'audience' => 'staff',
    'order' => 79,
    'summary' => 'Run the alliance market, where the alliance buys resources from members, and read the state of the lottery. Members are paid for a sale straight away, so changing what the market buys or pays is a dangerous endpoint.',
    'endpoints' => [
        'api.v1.staff.market.show' => [
            'summary' => 'Get the market overview',
            'description' => 'Every resource the alliance market knows with its current buy price, the limits for changing them, totals for the last 30 days and the 50 most recent sales.',
            'response' => ['data' => [
                'resources' => [$marketResource],
                'limits' => ['min_adjustment_percent' => -99.99, 'max_adjustment_percent' => 100, 'max_buy_cap_remaining' => 100000000],
                'stats_30_days' => ['volume' => 184500, 'total_paid' => 512340000, 'top_resource' => 'steel', 'top_resource_paid' => 201400000, 'total_remaining_cap' => 1250000],
                'recent_transactions' => [$transaction],
            ]],
            'notes' => [
                '`base_price` is the 24-hour average trade price. `final_price` is what the alliance pays a member per unit: the base price changed by `adjustment_percent`.',
                '`buy_cap_remaining` is how many more units the alliance will buy. Each sale lowers it.',
                'Members can only sell resources where `is_enabled` is true.',
                '`stats_30_days.volume` is units bought and `total_paid` is money paid out. `top_resource` is null when there were no sales.',
            ],
        ],
        'api.v1.staff.market.resources.toggle' => [
            'summary' => 'Enable or disable a market resource',
            'description' => 'Flips whether members can sell this resource to the alliance, and changes nothing else.',
            'path' => $resourcePath,
            'response' => ['data' => [...$marketResource, 'is_enabled' => false]],
            'response_status' => 200,
            'errors' => ['403' => $dangerousRefusal, '404' => 'No market resource has this ID.'],
            'notes' => ['Call it again with a new `Idempotency-Key` to flip back.'],
        ],
        'api.v1.staff.market.resources.update' => [
            'summary' => 'Set the price adjustment and buy cap of a market resource',
            'path' => $resourcePath,
            'body' => [
                'adjustment_percent' => ['type' => 'number', 'required' => true, 'description' => 'How far the price paid differs from the average trade price, in percent, from -99.99 to 100 with at most two decimals. -5 pays 5% under the average.', 'example' => -5],
                'buy_cap_remaining' => ['type' => 'number', 'required' => true, 'description' => 'How many more units the alliance will buy, from 0 to 100,000,000 with at most two decimals.', 'example' => 250000],
            ],
            'response' => ['data' => $marketResource],
            'errors' => [
                '403' => $dangerousRefusal,
                '404' => 'No market resource has this ID.',
                '422' => 'A value is missing or outside its limits.',
            ],
            'notes' => ['Both fields are required. The new price applies to the next sale.'],
        ],
        'api.v1.staff.lottery.show' => [
            'summary' => 'Get the lottery overview',
            'description' => 'The drawing that is open for ticket sales right now and the configuration the next drawing will start with.',
            'response' => ['data' => [
                'current_drawing' => [
                    'id' => 31,
                    'status' => 'open',
                    'starts_at' => '2026-12-13T00:00:00+00:00',
                    'ends_at' => '2026-12-20T00:00:00+00:00',
                    'sales_enabled' => true,
                    'ticket_price' => 50000,
                    'ticket_count' => 412,
                    'jackpot_amount' => 21540000,
                    'rollover_amount' => 3000000,
                    'jackpot_percentage' => 90,
                    'jackpot_contribution_per_ticket' => 45000,
                    'max_tickets_per_purchase' => 100,
                    'max_tickets_per_nation' => 10000,
                    'max_spend_per_nation' => 500000000,
                ],
                'next_drawing' => [
                    'sales_enabled' => true,
                    'ticket_price' => 50000,
                    'jackpot_percentage' => 90,
                    'jackpot_contribution_per_ticket' => 45000,
                    'max_tickets_per_purchase' => 100,
                    'max_tickets_per_nation' => 10000,
                    'max_spend_per_nation' => 500000000,
                ],
            ]],
            'notes' => [
                '`current_drawing` is null when no drawing is open.',
                '`jackpot_amount` includes `rollover_amount`, the part carried over from drawings nobody won.',
                '`jackpot_percentage` is the share of each ticket price that goes into the jackpot.',
                'The ticket price and jackpot share of the open drawing are fixed; `next_drawing` shows what the following one will use.',
                'This endpoint is read-only. The lottery configuration is changed on the website.',
            ],
        ],
    ],
];
