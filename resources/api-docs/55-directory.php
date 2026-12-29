<?php

$nation = [
    'id' => 654321,
    'nation_name' => 'Arrakis',
    'leader_name' => 'Paul',
    'alliance' => ['id' => 877, 'name' => 'Example Alliance', 'acronym' => 'EXA'],
    'alliance_position' => 'MEMBER',
    'continent' => 'AF',
    'color' => 'green',
    'num_cities' => 21,
    'score' => 3541.25,
    'vacation_mode_turns' => 0,
    'beige_turns' => 0,
    'flag' => 'https://politicsandwar.com/uploads/flag.png',
    'game_url' => 'https://politicsandwar.com/nation/id=654321',
    'synced_at' => '2026-12-17T13:00:04+00:00',
];

$alliance = [
    'id' => 877,
    'name' => 'Example Alliance',
    'acronym' => 'EXA',
    'rank' => 12,
    'score' => 412345.67,
    'average_score' => 3920.5,
    'color' => 'green',
    'accepting_members' => true,
    'synced_nation_count' => 105,
    'flag' => 'https://politicsandwar.com/uploads/alliance-flag.png',
    'game_url' => 'https://politicsandwar.com/alliance/id=877',
    'synced_at' => '2026-12-17T12:40:31+00:00',
];

$pagination = [
    'per_page' => ['type' => 'integer', 'description' => 'Results per page, at most 100.', 'default' => 25],
    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
];

$meta = ['current_page' => 1, 'from' => 1, 'last_page' => 1, 'per_page' => 25, 'to' => 1, 'total' => 1];

return [
    'key' => 'directory',
    'title' => 'Nation and alliance directory',
    'audience' => 'member',
    'order' => 55,
    'summary' => 'Look up the Politics & War nations and alliances this site has synced. Only facts anyone can see in the game are returned.',
    'endpoints' => [
        'api.v1.directory.nations.index' => [
            'summary' => 'Search nations',
            'description' => 'Finds nations by nation name, leader name or exact nation ID. Without `query` it lists all synced nations by name.',
            'query' => [
                'query' => ['type' => 'string', 'description' => 'Text to look for in the nation or leader name (matches anywhere, case-insensitive), or a nation ID. At most 64 characters.', 'example' => 'Arrakis'],
                'alliance_id' => ['type' => 'integer', 'description' => 'Only nations in this alliance.', 'example' => 877],
                ...$pagination,
            ],
            'response' => [
                'data' => [$nation],
                'links' => ['first' => 'https://nexus.example/api/v1/nations?query=Arrakis&page=1', 'last' => 'https://nexus.example/api/v1/nations?query=Arrakis&page=1', 'prev' => null, 'next' => null],
                'meta' => $meta,
            ],
            'errors' => ['422' => '`query` is longer than 64 characters or contains control characters, or `alliance_id` is not a positive integer.'],
            'notes' => [
                'With `query`, a nation whose name equals the text exactly comes first, then an exact leader-name match, then the rest by nation name.',
                'Only nations this site has synced are listed; how complete that is depends on the site. `synced_at` says when the record was last refreshed, so treat old records as possibly out of date.',
                'Nations deleted from the game are not returned.',
            ],
        ],
        'api.v1.directory.nations.show' => [
            'summary' => 'Get one nation',
            'path' => ['nation' => ['type' => 'integer', 'description' => 'Politics & War nation ID.', 'example' => 654321]],
            'response' => ['data' => $nation],
            'errors' => ['404' => 'This site has no synced nation with that ID (it may exist in the game but not be synced here, or have been deleted).'],
            'notes' => [
                '`alliance` is `null` for a nation without an alliance. `alliance_position` is `NOALLIANCE`, `APPLICANT`, `MEMBER`, `OFFICER`, `HEIR` or `LEADER`.',
                'Military counts, resources and anything from this site\'s own records (accounts, intel, linked users) are not part of the directory.',
            ],
        ],
        'api.v1.directory.alliances.index' => [
            'summary' => 'Search alliances',
            'description' => 'Finds alliances by name, acronym or exact alliance ID. Without `query` it lists all synced alliances by rank.',
            'query' => [
                'query' => ['type' => 'string', 'description' => 'Text to look for in the alliance name or acronym (matches anywhere, case-insensitive), or an alliance ID. At most 64 characters.', 'example' => 'Example'],
                ...$pagination,
            ],
            'response' => [
                'data' => [$alliance],
                'links' => ['first' => 'https://nexus.example/api/v1/alliances?query=Example&page=1', 'last' => 'https://nexus.example/api/v1/alliances?query=Example&page=1', 'prev' => null, 'next' => null],
                'meta' => $meta,
            ],
            'errors' => ['422' => '`query` is longer than 64 characters or contains control characters.'],
            'notes' => ['With `query`, an exact name match comes first, then an exact acronym match, then the rest by rank.'],
        ],
        'api.v1.directory.alliances.show' => [
            'summary' => 'Get one alliance',
            'path' => ['alliance' => ['type' => 'integer', 'description' => 'Politics & War alliance ID.', 'example' => 877]],
            'response' => ['data' => $alliance],
            'errors' => ['404' => 'This site has no synced alliance with that ID.'],
            'notes' => ['`synced_nation_count` counts the member nations this site has synced, which can be lower than the alliance\'s size in the game.'],
        ],
    ],
];
