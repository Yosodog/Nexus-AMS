<?php

return (static function (): array {
    $application = [
        'id' => 19,
        'nation_id' => 123456,
        'leader_name' => 'Ada',
        'status' => 'PENDING',
        'status_label' => 'Pending',
        'discord_user_id' => '314159265358979323',
        'discord_username' => 'ada',
        'discord_channel_id' => '998877665544332211',
        'submitted_at' => '2026-12-16T20:11:45+00:00',
        'updated_at' => '2026-12-16T20:12:03+00:00',
        'approved_at' => null,
        'approved_by_discord_id' => null,
        'denied_at' => null,
        'denied_by_discord_id' => null,
        'cancelled_at' => null,
        'cancelled_by_discord_id' => null,
    ];

    $message = [
        'id' => 4,
        'name' => 'Growth pitch',
        'subject' => 'Grow faster with us',
        'message' => '<p>We fund your first ten cities. Apply here: {apply_link}</p>',
        'is_active' => true,
        'tracking_url' => 'https://example.com/r/k3v9q2m1xz?cohort=8f2c1d7a9b3e4f60',
        'current_sends' => 120,
        'current_clicks' => 18,
        'current_click_rate' => 15,
        'lifetime_sends' => 940,
        'lifetime_clicks' => 101,
        'lifetime_click_rate' => 10.7,
        'created_at' => '2026-09-20T15:00:00+00:00',
        'updated_at' => '2026-12-17T09:30:00+00:00',
    ];

    $messageBody = [
        'name' => ['type' => 'string', 'required' => true, 'description' => 'Internal name for the variant. Up to 100 characters.', 'example' => 'Growth pitch'],
        'subject' => ['type' => 'string', 'required' => true, 'description' => 'In-game message subject. Up to 50 characters, the Politics & War limit.', 'example' => 'Grow faster with us'],
        'message' => ['type' => 'string', 'required' => true, 'description' => 'Message body (HTML allowed by the game). Put `{apply_link}` where the tracked apply link should go; if you leave it out the link is appended.', 'example' => '<p>We fund your first ten cities. Apply here: {apply_link}</p>'],
    ];

    $messagePath = [
        'message' => ['type' => 'integer', 'description' => 'Recruitment message ID, from `GET /admin/recruitment`.', 'example' => 4],
    ];

    return [
        'key' => 'staff-applications-recruitment',
        'title' => 'Applications and recruitment',
        'audience' => 'staff',
        'order' => 64,
        'summary' => 'Membership applications with their interview transcripts, and the recruitment messages sent to new nations. Intake and recruitment settings stay on the website.',
        'endpoints' => [
            'api.v1.staff.applications.index' => [
                'summary' => 'List applications',
                'description' => 'Membership applications, newest first. Ask for `status=pending` to get the review queue, which is returned oldest first so the longest-waiting applicant is on top.',
                'query' => [
                    'status' => ['type' => 'string', 'description' => 'Only applications in this state. Upper or lower case.', 'enum' => ['pending', 'approved', 'denied', 'cancelled']],
                    'nation_id' => ['type' => 'integer', 'description' => 'Only applications from this nation.', 'example' => 123456],
                    'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
                    'per_page' => ['type' => 'integer', 'description' => 'Rows per page, up to 100.', 'default' => 25],
                ],
                'response' => [
                    'data' => [$application],
                    'links' => ['first' => '…/admin/applications?page=1', 'last' => '…/admin/applications?page=2', 'prev' => null, 'next' => '…/admin/applications?page=2'],
                    'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 31, 'last_page' => 2],
                ],
                'errors' => [
                    '422' => '`status` is not one of the listed values.',
                ],
                'notes' => [
                    '`status` in the response is upper case: `PENDING`, `APPROVED`, `DENIED` or `CANCELLED`.',
                    '`leader_name` is the leader name at the time of applying and does not change if the nation is renamed.',
                    'The `*_by_discord_id` fields are the Discord user ID of the staff member who made the decision.',
                    'The list does not include interview messages. Fetch one application for its transcript.',
                ],
            ],
            'api.v1.staff.applications.show' => [
                'summary' => 'Get one application',
                'description' => 'One application with the logged interview transcript from its Discord channel, oldest message first.',
                'path' => [
                    'application' => ['type' => 'integer', 'description' => 'Application ID.', 'example' => 19],
                ],
                'response' => [
                    'data' => [
                        ...$application,
                        'messages' => [
                            [
                                'id' => 301,
                                'discord_user_id' => '271828182845904523',
                                'discord_username' => 'grace',
                                'is_staff' => true,
                                'content' => 'Welcome! What brings you to us?',
                                'sent_at' => '2026-12-16T20:14:10+00:00',
                            ],
                            [
                                'id' => 302,
                                'discord_user_id' => '314159265358979323',
                                'discord_username' => 'ada',
                                'is_staff' => false,
                                'content' => 'A friend recommended you.',
                                'sent_at' => '2026-12-16T20:15:42+00:00',
                            ],
                        ],
                    ],
                ],
                'errors' => [
                    '404' => 'No application has this ID.',
                ],
                'notes' => [
                    '`messages` is empty when nothing has been logged for the interview channel.',
                    '`is_staff` marks messages written by someone who can manage applications.',
                ],
            ],
            'api.v1.staff.applications.cancel' => [
                'summary' => 'Cancel a pending application',
                'description' => 'Closes a pending application without approving or denying it. The token owner is recorded as the person who cancelled it and the applicant\'s Discord state is brought in line afterwards.',
                'path' => [
                    'application' => ['type' => 'integer', 'description' => 'Application ID.', 'example' => 19],
                ],
                'response' => [
                    'data' => [
                        ...$application,
                        'status' => 'CANCELLED',
                        'status_label' => 'Cancelled',
                        'updated_at' => '2026-12-17T14:05:00+00:00',
                        'cancelled_at' => '2026-12-17T14:05:00+00:00',
                        'cancelled_by_discord_id' => '271828182845904523',
                    ],
                ],
                'response_status' => 200,
                'errors' => [
                    '404' => 'No application has this ID.',
                    '422' => 'The application is not pending (`code` is `invalid_status`). Only pending applications can be cancelled.',
                ],
                'notes' => [
                    'No request body is needed.',
                    'Cancelling cannot be undone. The applicant has to apply again.',
                    'Approving and denying applications is done from Discord, not through this API.',
                    '`cancelled_by_discord_id` is `null` if the token owner has no linked Discord account.',
                ],
            ],
            'api.v1.staff.recruitment.show' => [
                'summary' => 'Get the recruitment overview',
                'description' => 'The recruitment dashboard: every message variant with its A/B test counters, totals for the current test and for all time, and the 20 nations most recently messaged.',
                'response' => [
                    'data' => [
                        'messages' => [$message],
                        'stats' => [
                            'active_messages' => 2,
                            'cohort_started_at' => '2026-12-01T00:00:00+00:00',
                            'current_sends' => 240,
                            'current_clicks' => 31,
                            'current_click_rate' => 12.9,
                            'lifetime_sends' => 1810,
                            'lifetime_clicks' => 188,
                            'lifetime_click_rate' => 10.4,
                        ],
                        'recent_recipients' => [
                            [
                                'nation_id' => 765432,
                                'leader_name' => 'Linus',
                                'joined' => false,
                                'message_id' => 4,
                                'message_name' => 'Growth pitch',
                                'sent_at' => '2026-12-17T13:40:00+00:00',
                                'follow_up_scheduled_for' => '2026-12-20T01:40:00+00:00',
                                'follow_up_sent_at' => null,
                            ],
                        ],
                    ],
                ],
                'notes' => [
                    '"Current" counters cover the running A/B test, which restarts whenever a variant is created. "Lifetime" counters are never reset.',
                    'Click rates are percentages rounded to one decimal place. `stats.current_*` only counts active variants.',
                    '`tracking_url` is the link that replaces `{apply_link}` in the message body.',
                    '`joined` is true when the nation is now in the alliance. `leader_name` is `null` if the nation is no longer synced.',
                    'Recruitment settings (on/off switches and the follow-up message) are not part of this API.',
                ],
            ],
            'api.v1.staff.recruitment.messages.store' => [
                'summary' => 'Create a recruitment message',
                'description' => 'Adds a message variant to the A/B test. Creating a variant restarts the current test: the current send and click counters of every variant go back to zero. Lifetime counters are kept.',
                'body' => [
                    ...$messageBody,
                    'is_active' => ['type' => 'boolean', 'description' => 'Whether the variant is sent to new nations straight away. Left out, the variant is created paused.', 'default' => false, 'example' => true],
                ],
                'response' => ['data' => [...$message, 'current_sends' => 0, 'current_clicks' => 0, 'current_click_rate' => 0, 'lifetime_sends' => 0, 'lifetime_clicks' => 0, 'lifetime_click_rate' => 0]],
                'errors' => [
                    '422' => '`name`, `subject` or `message` is missing, or `subject` is longer than 50 characters.',
                ],
                'notes' => [
                    'This resets the running A/B test for all variants, even if the new variant is created paused.',
                ],
            ],
            'api.v1.staff.recruitment.messages.update' => [
                'summary' => 'Update a recruitment message',
                'description' => 'Replaces a variant\'s name, subject and body. Counters are not touched and the running test is not restarted.',
                'path' => $messagePath,
                'body' => [
                    ...$messageBody,
                    'is_active' => ['type' => 'boolean', 'description' => 'Set the variant active or paused. Left out, it stays as it is.', 'example' => true],
                ],
                'response' => ['data' => $message],
                'errors' => [
                    '404' => 'No message variant has this ID.',
                    '422' => '`name`, `subject` or `message` is missing, or `subject` is longer than 50 characters.',
                ],
                'notes' => [
                    '`name`, `subject` and `message` must all be sent, even the ones you are not changing.',
                ],
            ],
            'api.v1.staff.recruitment.messages.destroy' => [
                'summary' => 'Delete a recruitment message',
                'description' => 'Removes a variant from the A/B test. Nations already messaged with it keep their history.',
                'path' => $messagePath,
                'response' => ['data' => ['id' => 4, 'deleted' => true]],
                'errors' => [
                    '404' => 'No message variant has this ID, or it was already deleted.',
                ],
            ],
            'api.v1.staff.recruitment.messages.toggle' => [
                'summary' => 'Pause or resume a recruitment message',
                'description' => 'Flips a variant between active and paused and returns it in its new state. Paused variants are not sent to new nations.',
                'path' => $messagePath,
                'response' => ['data' => [...$message, 'is_active' => false]],
                'response_status' => 200,
                'errors' => [
                    '404' => 'No message variant has this ID.',
                ],
                'notes' => [
                    'No request body is needed. Calling it twice puts the variant back where it started, so read `is_active` in the response rather than assuming.',
                ],
            ],
        ],
    ];
})();
