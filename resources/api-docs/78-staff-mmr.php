<?php

$tierFields = [
    'money' => 250000,
    'steel' => 600,
    'aluminum' => 400,
    'munitions' => 500,
    'uranium' => 20,
    'food' => 3000,
    'gasoline' => 500,
    'barracks' => 5,
    'factories' => 5,
    'hangars' => 5,
    'drydocks' => 2,
    'missiles' => 0,
    'nukes' => 0,
    'spies' => 50,
];

$fallbackTier = ['id' => 1, 'city_count' => 0, 'is_fallback' => true, ...array_fill_keys(array_keys($tierFields), 0)];
$tier = ['id' => 8, 'city_count' => 20, 'is_fallback' => false, ...$tierFields];

$weights = ['money' => 20, 'steel' => 15, 'aluminum' => 15, 'munitions' => 15, 'gasoline' => 15, 'uranium' => 5, 'food' => 15];

$member = [
    'nation_id' => 123456,
    'leader_name' => 'Ada',
    'nation_name' => 'Lovelace',
    'num_cities' => 20,
    'tier_city_count' => 20,
    'mmr_score' => 93,
    'meets_unit_requirements' => true,
    'meets_resource_requirements' => false,
    'resources' => [
        'money' => ['required' => 5000000, 'have' => 7400000, 'met' => true],
        'steel' => ['required' => 12000, 'have' => 6400, 'met' => false],
        'aluminum' => ['required' => 8000, 'have' => 9100, 'met' => true],
        'munitions' => ['required' => 10000, 'have' => 10250, 'met' => true],
        'gasoline' => ['required' => 10000, 'have' => 11800, 'met' => true],
        'uranium' => ['required' => 400, 'have' => 950, 'met' => true],
        'food' => ['required' => 60000, 'have' => 88000, 'met' => true],
    ],
    'signed_in_at' => '2026-12-17T06:14:09+00:00',
];

return [
    'key' => 'staff-mmr',
    'title' => 'MMR',
    'audience' => 'staff',
    'order' => 78,
    'summary' => 'The minimum military and resource requirements (MMR) members must keep per city, the weights behind the MMR score, and how each member measures up.',
    'endpoints' => [
        'api.v1.staff.mmr.show' => [
            'summary' => 'Get MMR tiers, weights and member compliance',
            'description' => 'The MMR tiers ordered by city count, the resource weights of the score, and each alliance member measured against their tier.',
            'response' => ['data' => ['tiers' => [$fallbackTier, $tier], 'weights' => $weights, 'members' => [$member]]],
            'notes' => [
                'A tier applies to nations with exactly that many cities. The tier for city count 0 is the fallback for every city count without a tier of its own.',
                'Resource fields on a tier (`money`, `steel`, `aluminum`, `munitions`, `uranium`, `food`, `gasoline`) are amounts per city. `barracks`, `factories`, `hangars` and `drydocks` are improvements per city that must be filled with units, and `missiles` is missiles per city; `nukes` and `spies` are totals for the nation.',
                '`weights` are percentages that add up to 100. They decide how much each resource counts towards `mmr_score` (0 to 100).',
                '`members` only lists nations that have signed in on the site at least once, measured on their latest sign-in. `resources.*.have` counts what the nation holds plus its alliance bank accounts; `required` is the tier amount times the city count.',
            ],
        ],
        'api.v1.staff.mmr.tiers.store' => [
            'summary' => 'Create an MMR tier',
            'description' => 'Creates the tier for a city count with every requirement at 0. Fill it in with the update endpoint.',
            'body' => [
                'city_count' => ['type' => 'integer', 'required' => true, 'description' => 'City count the tier applies to (1 or higher). Only one tier may exist per city count.', 'example' => 20],
            ],
            'response' => ['data' => [...$tier, ...array_fill_keys(array_keys($tierFields), 0)]],
            'errors' => ['422' => 'The city count is missing, below 1 or already has a tier.'],
        ],
        'api.v1.staff.mmr.tiers.update' => [
            'summary' => 'Replace MMR tier requirements',
            'description' => 'Replaces the requirements of every tier you send, in one all-or-nothing change. Tiers you do not send are left alone.',
            'body' => [
                'tiers' => [
                    'type' => 'object',
                    'required' => true,
                    'description' => 'Requirements keyed by tier ID. Each value is an object with any of `money`, `steel`, `aluminum`, `munitions`, `uranium`, `food`, `gasoline`, `barracks`, `factories`, `hangars`, `drydocks`, `missiles`, `nukes` and `spies`, as whole numbers of 0 or more.',
                    'example' => ['8' => $tierFields],
                ],
            ],
            'response' => ['data' => ['tiers' => [$fallbackTier, $tier]]],
            'errors' => ['422' => 'A tier ID does not exist, a value is negative or not whole, or an unknown field was sent. Nothing is changed when any tier is rejected.'],
            'notes' => [
                'For each tier you send this is a full replacement: a field you leave out of that tier becomes 0. Read the tiers first and send back everything you want to keep.',
                'The response lists every tier after the change.',
            ],
        ],
        'api.v1.staff.mmr.tiers.destroy' => [
            'summary' => 'Delete an MMR tier',
            'description' => 'Deletes one tier. Nations with that city count then fall back to the tier for city count 0.',
            'body' => [
                'tier_id' => ['type' => 'integer', 'required' => true, 'description' => 'ID of the tier to delete.', 'example' => 8],
            ],
            'response' => ['data' => ['tiers' => [$fallbackTier]]],
            'errors' => ['422' => 'The tier does not exist, or it is the protected fallback tier for city count 0 (`code` is `invalid_tier`).'],
            'notes' => ['Send the ID as a JSON body on the DELETE request.'],
        ],
        'api.v1.staff.mmr.weights.update' => [
            'summary' => 'Set MMR resource weights',
            'description' => 'Replaces how much each resource counts towards the MMR score.',
            'body' => [
                'weights' => [
                    'type' => 'object',
                    'required' => true,
                    'description' => 'A weight for every one of `money`, `steel`, `aluminum`, `munitions`, `gasoline`, `uranium` and `food`. Each is 0 or more and together they must add up to 100.',
                    'example' => $weights,
                ],
            ],
            'response' => ['data' => ['weights' => $weights]],
            'errors' => ['422' => 'A resource is missing or negative, or the weights do not add up to 100.'],
            'notes' => ['Weights are rounded to two decimals. The scores in the MMR overview use the new weights straight away.'],
        ],
    ],
];
