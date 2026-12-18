<?php

$sale = [
    'id' => 880,
    'resource' => 'steel',
    'amount' => 250,
    'unit_price' => 4410,
    'adjustment_percent' => 5,
    'money_paid' => 1102500,
    'account_id' => 12,
    'sold_at' => '2026-12-17T14:03:11+00:00',
];

$ticket = [
    'id' => 9311,
    'drawing_id' => 27,
    'code' => 'K7Q',
    'price_paid' => 50000,
    'jackpot_contribution' => 45000,
    'account_id' => 12,
    'account' => ['id' => 12, 'name' => 'Primary'],
    'purchased_at' => '2026-12-17T14:03:11+00:00',
];

$accountId = static fn (string $what): array => [
    'type' => 'integer', 'required' => true, 'description' => "One of your accounts. {$what}", 'example' => 12,
];

return [
    'key' => 'market',
    'title' => 'Market, trade prices and lottery',
    'audience' => 'member',
    'order' => 35,
    'summary' => 'The alliance market buys resources from your accounts for money at a posted price. The weekly lottery sells three-character tickets; one code is drawn each week and the holder wins the jackpot. Trade prices are the game\'s recent average market prices.',
    'endpoints' => [
        'api.v1.market.show' => [
            'summary' => 'Get market prices and your recent sales',
            'description' => 'Every resource the alliance is buying right now, the price it pays per unit, how much more it will buy, and your last 20 sales.',
            'response' => [
                'data' => [
                    'resources' => [
                        ['resource' => 'steel', 'unit_price' => 4410, 'base_price' => 4200, 'adjustment_percent' => 5, 'buy_cap_remaining' => 148500, 'sold_out' => false],
                        ['resource' => 'uranium', 'unit_price' => 3135, 'base_price' => 3300, 'adjustment_percent' => -5, 'buy_cap_remaining' => 0, 'sold_out' => true],
                    ],
                    'recent_sales' => [$sale],
                ],
            ],
            'errors' => ['403' => 'Your nation is not in the alliance (`code: forbidden`).'],
            'notes' => [
                '`unit_price` is what you are paid per unit: the game\'s 24 hour average price (`base_price`) changed by `adjustment_percent`. It moves as game prices move, so a sale is paid at the price at the moment it runs, not the price you read earlier.',
                '`buy_cap_remaining` is how many more units the alliance will buy from all members together. Resources the alliance is not buying are left out of the list.',
            ],
        ],
        'api.v1.market.sales.store' => [
            'summary' => 'Sell a resource to the market',
            'description' => 'Sells a resource from one of your accounts to the alliance. The resource leaves the account and the money is paid into the same account at once. A sale cannot be undone.',
            'body' => [
                'account_id' => $accountId('The resource is taken from it and the money is paid into it.'),
                'resource' => [
                    'type' => 'string',
                    'required' => true,
                    'description' => 'What to sell.',
                    'enum' => ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'],
                    'example' => 'steel',
                ],
                'amount' => ['type' => 'number', 'required' => true, 'description' => 'Units to sell: at least 1, at most 2 decimal places.', 'example' => 250],
            ],
            'response' => ['data' => $sale],
            'errors' => [
                '422' => 'The account is not yours or is frozen, it does not hold enough of the resource, the alliance is not buying that resource or the amount is above its remaining cap, there is no current price, your nation is an applicant, outside the alliance or in vacation mode, or you manage the market yourself. The `errors` object names the field.',
            ],
            'notes' => [
                '`money_paid` is `amount` × `unit_price`, rounded to cents.',
                'Members who hold the market management permission cannot sell to the market.',
            ],
        ],
        'api.v1.lottery.show' => [
            'summary' => 'Get the current lottery drawing',
            'description' => 'The drawing that is open this week, how many tickets you hold and may still buy, and the results of the last 10 drawings.',
            'response' => [
                'data' => [
                    'drawing' => [
                        'id' => 27,
                        'status' => 'open',
                        'starts_at' => '2026-12-13T00:00:00+00:00',
                        'ends_at' => '2026-12-20T00:00:00+00:00',
                        'sales_enabled' => true,
                        'ticket_price' => 50000,
                        'jackpot_amount' => 5445000,
                        'rollover_amount' => 1350000,
                        'jackpot_percent' => 90,
                        'jackpot_contribution_per_ticket' => 45000,
                        'tickets_sold' => 91,
                        'tickets_remaining' => 46565,
                        'total_codes' => 46656,
                        'max_tickets_per_purchase' => 100,
                        'max_tickets_per_nation' => 10000,
                    ],
                    'my_ticket_count' => 3,
                    'nation_tickets_remaining' => 9997,
                    'recent_drawings' => [
                        ['id' => 26, 'ends_at' => '2026-12-13T00:00:00+00:00', 'drawn_at' => '2026-12-13T00:00:07+00:00', 'winning_code' => 'Z0M', 'winner' => null, 'tickets_sold' => 30, 'jackpot_amount' => 1350000],
                        ['id' => 25, 'ends_at' => '2026-12-06T00:00:00+00:00', 'drawn_at' => '2026-12-06T00:00:05+00:00', 'winning_code' => 'A4T', 'winner' => 'Ada', 'tickets_sold' => 412, 'jackpot_amount' => 18540000],
                    ],
                ],
            ],
            'errors' => ['403' => 'The lottery is only for current alliance members. Applicants and nations outside the alliance are refused.'],
            'notes' => [
                'A drawing runs from Sunday 00:00 UTC to the next Sunday 00:00 UTC. Sales close at `ends_at`.',
                'Each ticket gets a random code of three characters (0-9, A-Z), and every code is sold at most once per drawing. One of the `total_codes` codes is drawn; if nobody holds it, the jackpot rolls over into the next drawing (`rollover_amount`).',
                '`jackpot_percent` of each ticket price goes into the jackpot.',
                '`sales_enabled: false` means staff have paused ticket sales for this drawing.',
                '`nation_tickets_remaining` counts tickets bought by anyone in your nation. `recent_drawings[].winner` is the winner\'s leader name, or `null` when the code had no holder.',
            ],
        ],
        'api.v1.lottery.tickets.index' => [
            'summary' => 'List your tickets in the current drawing',
            'description' => 'The tickets you bought in the drawing that is open now, newest first.',
            'query' => [
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                'per_page' => ['type' => 'integer', 'description' => 'Tickets per page, at most 100.', 'default' => 25],
            ],
            'response' => [
                'data' => [$ticket],
                'links' => ['first' => '…/lottery/tickets?page=1', 'last' => '…/lottery/tickets?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1, 'drawing_id' => 27],
            ],
            'errors' => ['403' => 'The lottery is only for current alliance members.'],
            'notes' => ['Tickets from earlier drawings are not listed.'],
        ],
        'api.v1.lottery.tickets.store' => [
            'summary' => 'Buy lottery tickets',
            'description' => 'Buys tickets in the open drawing with money from one of your accounts and returns their codes. Tickets cannot be refunded.',
            'body' => [
                'account_id' => $accountId('The ticket price is taken from it.'),
                'quantity' => ['type' => 'integer', 'required' => true, 'description' => 'How many tickets to buy, at least 1. The drawing\'s `max_tickets_per_purchase` and your `nation_tickets_remaining` cap it.', 'example' => 2],
                'drawing_id' => ['type' => 'integer', 'description' => 'The drawing to buy into. Leave it out to buy into the open drawing. Send the `drawing.id` you read if you want the purchase refused, instead of moved, when a new week has started in between.'],
            ],
            'response' => [
                'data' => [
                    'drawing_id' => 27,
                    'quantity' => 2,
                    'total_cost' => 100000,
                    'tickets' => [$ticket, [...$ticket, 'id' => 9312, 'code' => '3BX']],
                ],
            ],
            'errors' => [
                '403' => 'The lottery is only for current alliance members.',
                '422' => 'The account is not yours, is frozen or does not hold enough money; the quantity is above a limit; ticket sales are paused; the drawing is closed or sold out; or the Idempotency-Key was already used for a different purchase.',
                '429' => 'More than 10 purchases from your nation in a minute.',
            ],
            'notes' => [
                'The Idempotency-Key also identifies the purchase permanently: repeating a request with the same key returns the same tickets and never charges twice, even days later. Use a new key for every new purchase.',
                'The total is `quantity` × `ticket_price` of the drawing.',
            ],
        ],
        'api.v1.trade-prices.average-24h' => [
            'summary' => 'Get average trade prices',
            'description' => 'The game\'s average market price for each resource over the 24 most recent price samples (normally one per hour), rounded to whole dollars. These are the base prices the alliance market and the MMR Assistant start from.',
            'response' => [
                'window_hours' => 24,
                'prices' => [
                    'coal' => 3600, 'oil' => 3450, 'uranium' => 3300, 'iron' => 3520, 'bauxite' => 3480, 'lead' => 3610,
                    'gasoline' => 3986, 'munitions' => 2310, 'steel' => 4200, 'aluminum' => 2950, 'food' => 128, 'credits' => 24500000,
                ],
            ],
            'notes' => [
                'This is an older endpoint and keeps its original shape: the result is not wrapped in `data`.',
                'A price of 0 means no samples have been collected yet.',
            ],
        ],
    ],
];
