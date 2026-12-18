<?php

$alert = [
    'id' => 31,
    'name' => 'Cheap steel',
    'type' => 'market',
    'type_label' => 'Market price alert',
    'target_id' => null,
    'events' => [['key' => 'market.price.crossed', 'label' => 'Market price crossed']],
    'market' => ['resource' => 'steel', 'direction' => 'below', 'threshold' => 3000.0],
    'active' => true,
    'status' => 'active',
    'status_reason' => null,
    'cooldown_minutes' => 60,
    'rearm_percent' => 1.0,
    'delivery_mode' => 'immediate',
    'discord_enabled' => true,
    'timezone' => null,
    'expires_at' => null,
    'last_evaluated_at' => '2026-12-17T13:55:00+00:00',
    'last_triggered_at' => null,
    'created_at' => '2026-12-10T09:12:40+00:00',
    'updated_at' => '2026-12-10T09:12:40+00:00',
];

$nationAlert = [
    ...$alert,
    'id' => 32,
    'name' => 'Rival city watch',
    'type' => 'nation',
    'type_label' => 'Nation watch',
    'target_id' => 654321,
    'events' => [
        ['key' => 'nation.city_count.changed', 'label' => 'Nation city count changed'],
        ['key' => 'nation.beige.exited', 'label' => 'Nation beige exited'],
    ],
    'market' => null,
    'cooldown_minutes' => 90,
    'delivery_mode' => 'weekly',
];

$delivery = [
    'id' => 9102,
    'alert_id' => 31,
    'destination' => 'web',
    'delivery_mode' => 'immediate',
    'status' => 'delivered',
    'reason_code' => null,
    'scheduled_at' => null,
    'queued_at' => null,
    'delivered_at' => '2026-12-17T14:02:09+00:00',
    'failed_at' => null,
];

$discordDelivery = [
    ...$delivery,
    'id' => 9103,
    'destination' => 'discord_dm',
    'status' => 'queued',
    'queued_at' => '2026-12-17T14:02:09+00:00',
    'delivered_at' => null,
];

$settings = [
    'timezone' => 'America/New_York',
    'quiet_hours_start' => '23:00',
    'quiet_hours_end' => '07:00',
    'default_digest_time' => '08:30',
    'default_digest_weekday' => 2,
    'discord_enabled' => true,
    'resource_shortfall_alerts_enabled' => false,
    'saved' => true,
];

$alertBody = [
    'type' => ['type' => 'string', 'required' => true, 'description' => 'What to watch: a nation, an alliance or a market price.', 'enum' => ['nation', 'alliance', 'market'], 'example' => 'market'],
    'name' => ['type' => 'string', 'description' => 'Your own label, at most 100 characters. Without one the alert is shown as e.g. "Steel price" or "Nation #654321".', 'example' => 'Cheap steel'],
    'target_id' => ['type' => 'integer', 'description' => 'Required for `nation` and `alliance` alerts: the Politics & War nation or alliance ID to watch. It must be one this site has synced (look it up in the directory).'],
    'events' => ['type' => 'array', 'description' => 'Required for `nation` and `alliance` alerts: one or more event keys from `meta.options` of `GET /alerts`, e.g. `["nation.city_count.changed"]`. Nation events cannot be used on an alliance alert and the other way round.'],
    'resource' => ['type' => 'string', 'description' => 'Required for `market` alerts: the resource to watch.', 'enum' => ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food', 'credits'], 'example' => 'steel'],
    'direction' => ['type' => 'string', 'description' => 'Required for `market` alerts: fire when the price goes `above` or `below` the threshold.', 'enum' => ['above', 'below'], 'example' => 'below'],
    'threshold' => ['type' => 'number', 'description' => 'Required for `market` alerts: the price to cross, from 0.01 to 1,000,000,000.', 'example' => 3000],
    'cooldown_minutes' => ['type' => 'integer', 'description' => 'Minimum minutes between two alerts from this subscription, 5 to 10080 (one week).', 'default' => 60],
    'delivery_mode' => ['type' => 'string', 'description' => 'Send each alert at once or collect them into a daily or weekly digest.', 'enum' => ['immediate', 'daily', 'weekly'], 'default' => 'immediate'],
    'discord_enabled' => ['type' => 'boolean', 'description' => 'Also send this alert as a Discord DM. Every alert is always recorded in your alert activity.', 'default' => false],
    'rearm_percent' => ['type' => 'number', 'description' => 'Market alerts only: how far (in percent, 0.01 to 25) the price must move back across the threshold before the alert can fire again.', 'default' => 1],
    'timezone' => ['type' => 'string', 'description' => 'IANA timezone used for this alert\'s digests, e.g. `Europe/Berlin`. Defaults to the timezone in your alert settings.'],
    'expires_at' => ['type' => 'string', 'description' => 'Optional date and time (ISO 8601, in the future) after which the alert stops for good.'],
];

$notEligible = 'Alerts are only for verified alliance members (not applicants) with a linked Discord account.';
$duplicate = 'Validation failed. Besides field errors this includes: an identical active alert already exists (`errors.alert`), you already have 25 active alerts (`errors.type`), the target nation or alliance is not known to this site (`errors.target_id`), or an event does not belong to the alert type (`errors.events`).';

return [
    'key' => 'alerts',
    'title' => 'Alerts',
    'audience' => 'member',
    'order' => 50,
    'summary' => 'Custom alerts that watch a nation, an alliance or a market price for you, your delivery preferences, and the inbox of alerts you have received.',
    'endpoints' => [
        'api.v1.alerts.index' => [
            'summary' => 'List your alerts',
            'description' => 'Your alerts, newest first, including paused and expired ones. `meta.options` lists every event key and market resource a new alert can use.',
            'query' => [
                'per_page' => ['type' => 'integer', 'description' => 'Alerts per page, at most 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$nationAlert, $alert],
                'links' => ['first' => 'https://nexus.example/api/v1/alerts?page=1', 'last' => 'https://nexus.example/api/v1/alerts?page=1', 'prev' => null, 'next' => null],
                'meta' => [
                    'current_page' => 1,
                    'from' => 1,
                    'last_page' => 1,
                    'per_page' => 25,
                    'to' => 2,
                    'total' => 2,
                    'max_active_alerts' => 25,
                    'options' => [
                        'nation_events' => [
                            ['key' => 'nation.alliance.changed', 'label' => 'Nation alliance changed'],
                            ['key' => 'nation.vacation.entered', 'label' => 'Nation vacation entered'],
                            ['key' => 'nation.vacation.exited', 'label' => 'Nation vacation exited'],
                            ['key' => 'nation.beige.exited', 'label' => 'Nation beige exited'],
                            ['key' => 'nation.city_count.changed', 'label' => 'Nation city count changed'],
                            ['key' => 'nation.active_wars.changed', 'label' => 'Nation active wars changed'],
                        ],
                        'alliance_events' => [
                            ['key' => 'alliance.membership.changed', 'label' => 'Alliance membership changed'],
                            ['key' => 'alliance.treaty.changed', 'label' => 'Alliance treaty changed'],
                        ],
                        'market_resources' => ['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food', 'credits'],
                    ],
                ],
            ],
            'errors' => ['403' => $notEligible],
            'notes' => [
                '`status` is `active`, `paused`, `expired`, `suspended_ineligible` or `destination_unhealthy`; `status_reason` says why when it is not active (for example `user_paused` or `expired`).',
                '`market` is only set for market alerts and `target_id` only for nation and alliance alerts.',
            ],
        ],
        'api.v1.alerts.store' => [
            'summary' => 'Create an alert',
            'description' => 'Creates an active alert. The value at the moment of creation becomes the baseline, so the alert fires on the next change, not for the current state.',
            'body' => $alertBody,
            'response' => ['data' => $alert],
            'errors' => [
                '403' => $notEligible,
                '422' => $duplicate,
            ],
            'notes' => [
                'You can have at most 25 active alerts. Paused and expired alerts do not count.',
                'Older short event names such as `city_count_changed` are still accepted, but responses always use the dotted keys.',
            ],
        ],
        'api.v1.alerts.update' => [
            'summary' => 'Replace an alert',
            'description' => 'Replaces every setting of one alert, so send the full definition, not only the fields that change. If what the alert watches changes (type, target, events, resource, direction or threshold) its baseline is reset; changing only delivery settings keeps it.',
            'path' => ['alertSubscription' => ['type' => 'integer', 'description' => 'The alert `id`.', 'example' => 31]],
            'body' => $alertBody,
            'response' => ['data' => $alert],
            'errors' => [
                '403' => $notEligible,
                '404' => 'The alert does not exist or is not yours.',
                '422' => $duplicate,
            ],
            'notes' => ['Fields you leave out go back to their defaults (for example `discord_enabled` becomes false and `expires_at` is cleared).'],
        ],
        'api.v1.alerts.status' => [
            'summary' => 'Pause or resume an alert',
            'path' => ['alertSubscription' => ['type' => 'integer', 'description' => 'The alert `id`.', 'example' => 31]],
            'body' => [
                'is_active' => ['type' => 'boolean', 'required' => true, 'description' => '`false` pauses the alert, `true` resumes it.', 'example' => false],
            ],
            'response' => ['data' => [...$alert, 'active' => false, 'status' => 'paused', 'status_reason' => 'user_paused']],
            'errors' => [
                '403' => $notEligible,
                '404' => 'The alert does not exist or is not yours.',
                '422' => 'Resuming is refused when you already have 25 active alerts, when the alert has expired (create a new one instead) or when an identical active alert exists.',
            ],
            'notes' => ['Resuming starts from a fresh baseline: changes that happened while the alert was paused are not reported.'],
        ],
        'api.v1.alerts.test' => [
            'summary' => 'Send a test of a saved alert',
            'description' => 'Sends yourself a sample of this alert through the same delivery path as a real one, so you can check that it reaches your alert activity and, when enabled, your Discord DMs. It is marked as a test everywhere.',
            'path' => ['alertSubscription' => ['type' => 'integer', 'description' => 'The alert `id`.', 'example' => 31]],
            'response' => ['data' => ['event_key' => 'market.price.crossed', 'is_test' => true, 'queued' => true, 'deliveries' => [$delivery, $discordDelivery]]],
            'response_status' => 200,
            'errors' => [
                '403' => $notEligible,
                '404' => 'The alert does not exist or is not yours.',
                '429' => 'Code `rate_limited`: at most 3 alert tests a minute, counted together across the website, the Discord bot and the API. `retry_after_seconds` and the `Retry-After` header say how long to wait.',
            ],
            'notes' => [
                '`queued` is true when a Discord DM is on its way; its final result appears later in `GET /alerts/activity`.',
                'A delivery with `status: "suppressed"` was deliberately not sent; `reason_code` says why (for example Discord delivery is switched off in your alert settings).',
            ],
        ],
        'api.v1.alerts.destroy' => [
            'summary' => 'Delete an alert',
            'description' => 'Deletes the alert for good. Alerts it already sent stay in your alert activity.',
            'path' => ['alertSubscription' => ['type' => 'integer', 'description' => 'The alert `id`.', 'example' => 31]],
            'response' => ['data' => ['deleted' => true]],
            'errors' => [
                '403' => $notEligible,
                '404' => 'The alert does not exist or is not yours.',
            ],
        ],
        'api.v1.alerts.preview' => [
            'summary' => 'Preview a draft alert',
            'description' => 'Validates an alert definition exactly like creating it would and describes what it would watch. Nothing is saved or sent.',
            'body' => $alertBody,
            'response' => [
                'data' => [
                    'name' => 'Cheap steel',
                    'type' => 'market',
                    'type_label' => 'Market price alert',
                    'target_id' => null,
                    'events' => [['key' => 'market.price.crossed', 'label' => 'Market price crossed']],
                    'condition' => 'Steel below 3,000.00',
                    'cooldown_minutes' => 60,
                    'rearm_percent' => 1.0,
                    'expires_at' => null,
                    'can_save' => true,
                    'delivery' => ['mode' => 'immediate', 'discord_enabled' => false, 'timezone' => null],
                ],
            ],
            'response_status' => 200,
            'errors' => [
                '403' => $notEligible,
                '422' => 'The definition is not valid; the same field errors as creating an alert.',
            ],
            'notes' => ['`can_save` is false when you are already at the limit of 25 active alerts. The preview does not check for an identical existing alert.'],
        ],
        'api.v1.alerts.test-draft' => [
            'summary' => 'Send a test of a draft alert',
            'description' => 'Sends yourself a sample of an alert definition without saving it. Use it to try delivery settings before creating the alert.',
            'body' => $alertBody,
            'response' => ['data' => ['event_key' => 'market.price.crossed', 'is_test' => true, 'queued' => false, 'deliveries' => [[...$delivery, 'alert_id' => null]]]],
            'response_status' => 200,
            'errors' => [
                '403' => $notEligible,
                '422' => 'The definition is not valid; the same field errors as creating an alert.',
                '429' => 'Code `rate_limited`: at most 3 alert tests a minute, shared with tests of saved alerts.',
            ],
            'notes' => ['The test is recorded in your alert activity even though no alert was saved.'],
        ],
        'api.v1.alerts.settings.show' => [
            'summary' => 'Get your alert settings',
            'description' => 'Delivery preferences that apply to all of your alerts: timezone, quiet hours, when digests are sent and the master switch for Discord DMs.',
            'response' => ['data' => $settings],
            'errors' => ['403' => $notEligible],
            'notes' => [
                'Times are `HH:MM` (24-hour) in `timezone`. `default_digest_weekday` is 1 (Monday) to 7 (Sunday).',
                '`saved` is false until you store settings for the first time; until then the values shown are the defaults in effect.',
                'Quiet hours are off when both `quiet_hours_start` and `quiet_hours_end` are `null`.',
            ],
        ],
        'api.v1.alerts.settings.update' => [
            'summary' => 'Replace your alert settings',
            'description' => 'Stores all delivery preferences at once.',
            'body' => [
                'timezone' => ['type' => 'string', 'required' => true, 'description' => 'IANA timezone name.', 'example' => 'America/New_York'],
                'quiet_hours_start' => ['type' => 'string', 'description' => 'Start of quiet hours as `HH:MM`. Send it together with `quiet_hours_end`, or leave both out (or `null`) to switch quiet hours off.', 'example' => '23:00'],
                'quiet_hours_end' => ['type' => 'string', 'description' => 'End of quiet hours as `HH:MM`. Must differ from the start; it may be earlier than the start to span midnight.', 'example' => '07:00'],
                'default_digest_time' => ['type' => 'string', 'required' => true, 'description' => 'Time of day digests are sent, `HH:MM`.', 'example' => '08:30'],
                'default_digest_weekday' => ['type' => 'integer', 'required' => true, 'description' => 'Day weekly digests are sent: 1 (Monday) to 7 (Sunday).', 'example' => 2],
                'discord_enabled' => ['type' => 'boolean', 'required' => true, 'description' => 'Master switch for alert DMs on Discord. When false no alert is sent to Discord, whatever the alert itself says.', 'example' => true],
                'resource_shortfall_alerts_enabled' => ['type' => 'boolean', 'description' => 'Whether to receive resource shortfall alerts. Left unchanged when omitted.'],
            ],
            'response' => ['data' => $settings],
            'errors' => [
                '403' => $notEligible,
                '422' => 'A required field is missing, the timezone is unknown, a time is not `HH:MM`, only one of the quiet-hour times was sent, or both quiet-hour times are the same.',
            ],
        ],
        'api.v1.alerts.activity.index' => [
            'summary' => 'List your alert activity',
            'description' => 'Your alert inbox, newest first: every alert and test sent to you, with a receipt for each place it was delivered.',
            'query' => [
                'limit' => ['type' => 'integer', 'description' => 'Entries to return, 1 to 100.', 'default' => 30],
                'before_delivery_id' => ['type' => 'integer', 'description' => 'Return entries older than this `activity_id`. Pass `meta.next_cursor` from the previous response to get the next page.'],
            ],
            'response' => [
                'data' => [[
                    'activity_id' => 9102,
                    'event_key' => 'market.price.crossed',
                    'event_label' => 'Market price crossed',
                    'severity' => 'normal',
                    'summary' => 'Steel below 3,000.00',
                    'details' => ['resource' => 'steel', 'direction' => 'below', 'threshold' => 3000],
                    'is_test' => false,
                    'occurred_at' => '2026-12-17T14:02:08+00:00',
                    'observed_at' => '2026-12-17T14:00:00+00:00',
                    'stale_at' => null,
                    'read_at' => null,
                    'deliveries' => [$delivery, [...$discordDelivery, 'status' => 'delivered', 'delivered_at' => '2026-12-17T14:02:11+00:00']],
                ]],
                'meta' => ['next_cursor' => 9051],
            ],
            'errors' => [
                '403' => $notEligible,
                '422' => '`limit` is outside 1-100 or `before_delivery_id` is not a positive integer.',
            ],
            'notes' => [
                'This list uses a cursor instead of page numbers: keep requesting with `before_delivery_id = meta.next_cursor` until `next_cursor` is `null`.',
                '`details` holds `label`, or `resource`, `direction` and `threshold` for market alerts, when the alert carries them; it can be an empty object.',
                'A delivery `status` is one of `pending`, `scheduled`, `queued`, `delivered`, `suppressed`, `undeliverable`, `failed`, `quarantined`, `cancelled`, `superseded`. `destination` is `web` (this inbox) or `discord_dm`.',
            ],
        ],
        'api.v1.alerts.activity.read' => [
            'summary' => 'Mark an activity entry read or unread',
            'path' => ['alertDelivery' => ['type' => 'integer', 'description' => 'The `activity_id` from the activity list.', 'example' => 9102]],
            'body' => [
                'read' => ['type' => 'boolean', 'required' => true, 'description' => '`true` marks the entry read, `false` marks it unread again.', 'example' => true],
            ],
            'response' => ['data' => ['activity_id' => 9102, 'read_at' => '2026-12-17T14:20:00+00:00']],
            'errors' => [
                '403' => $notEligible,
                '404' => 'The entry does not exist or is not in your inbox. Use the `activity_id`, not the `id` of one of its deliveries.',
                '422' => '`read` is missing or not a boolean.',
            ],
        ],
    ],
];
