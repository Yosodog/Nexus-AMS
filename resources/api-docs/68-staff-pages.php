<?php

$metadata = ['title' => 'New member guide', 'description' => 'What to do in your first week.', 'audience' => 'member'];

$page = [
    'id' => 7,
    'slug' => 'new-member-guide',
    'status' => 'published',
    'status_label' => 'Live',
    'is_live' => true,
    'is_special' => false,
    'page_metadata' => $metadata,
    'draft_metadata' => $metadata,
    'published_metadata' => $metadata,
    'draft' => '<h2>Welcome</h2><p>Start by joining Discord.</p>',
    'published' => '<h2>Welcome</h2><p>Start by joining Discord.</p>',
    'created_at' => '2026-11-02T18:20:00+00:00',
    'updated_at' => '2026-12-17T14:05:31+00:00',
];

$version = [
    'id' => 58,
    'status' => 'published',
    'content' => '<h2>Welcome</h2><p>Start by joining Discord.</p>',
    'page_metadata' => $metadata,
    'created_at' => '2026-12-17T14:05:31+00:00',
    'published_at' => '2026-12-17T14:05:31+00:00',
    'user' => ['id' => 42, 'name' => 'Ada'],
];

$draftVersion = [...$version, 'id' => 59, 'status' => 'draft', 'published_at' => null];

$activity = [
    'id' => 131,
    'action' => 'published',
    'metadata' => ['version_id' => 58],
    'created_at' => '2026-12-17T14:05:31+00:00',
    'user' => ['id' => 42, 'name' => 'Ada'],
];

$pageId = ['page' => ['type' => 'integer', 'description' => 'Page ID (not the slug).', 'example' => 7]];

$contentBody = [
    'content' => ['type' => 'string', 'required' => true, 'description' => 'The page body as HTML. It is cleaned on the server before it is stored; see the notes.', 'example' => '<h2>Welcome</h2><p>Start by joining Discord.</p>'],
    'page_metadata' => ['type' => 'object', 'description' => 'Change the page details at the same time: `title` (required, at most 255 characters), `audience` (required, `public` or `member`) and `description` (optional, at most 320 characters). Leave the whole object out to keep the current details.', 'example' => $metadata],
];

$sanitizing = 'The HTML is cleaned on the server with the same allowlist as the website editor, and what comes back in the response is what was stored. Scripts, styles, forms, event-handler attributes (`onclick`, `onerror`, …) and `javascript:` links are removed. Images must use an `http(s)` address or a `/storage/` path. Embedded frames are only kept for YouTube.';

$notFound = 'No page has that ID.';

return [
    'key' => 'staff-pages',
    'title' => 'Custom pages',
    'audience' => 'staff',
    'order' => 68,
    'summary' => 'The custom content pages of the site: read them, edit drafts, publish, unpublish and restore earlier versions.',
    'endpoints' => [
        'api.v1.staff.pages.index' => [
            'summary' => 'List custom pages',
            'description' => 'Every custom page, ordered by slug, with its draft and published HTML.',
            'query' => [
                'per_page' => ['type' => 'integer', 'description' => 'Pages per page, at most 100.', 'default' => 25],
                'page' => ['type' => 'integer', 'description' => 'Page number.', 'default' => 1],
            ],
            'response' => [
                'data' => [$page],
                'links' => ['first' => '…/admin/pages?page=1', 'last' => '…/admin/pages?page=1', 'prev' => null, 'next' => null],
                'meta' => ['current_page' => 1, 'per_page' => 25, 'total' => 1, 'last_page' => 1],
            ],
            'notes' => [
                '`status` is `published` when the live page equals the draft and `draft` otherwise. `status_label` spells out the four possible states: `Live`, `Live with unpublished changes`, `Unpublished` (was live before) and `Never published`.',
                '`is_live` says whether visitors can open the page right now. `published` is the live HTML, or `null` when the page is not live.',
                '`page_metadata` is the title, description and audience the editor works with: the draft\'s details, or the published ones when there is no draft. `audience` is `public` (anyone) or `member` (signed-in members only).',
                'The page with slug `apply` is the application page (`is_special` is true). It has no page details (`page_metadata` is `null`) and cannot be unpublished.',
                'A page is served on the website at `/pages/{slug}`.',
            ],
        ],
        'api.v1.staff.pages.show' => [
            'summary' => 'Get one custom page',
            'description' => 'One page with its latest saved draft, its latest published version and its 10 most recent editing events.',
            'path' => $pageId,
            'response' => [
                'data' => [
                    'page' => $page,
                    'latest_draft' => $draftVersion,
                    'latest_published' => $version,
                    'recent_activity' => [$activity],
                ],
            ],
            'errors' => ['404' => $notFound],
            'notes' => [
                '`latest_draft` and `latest_published` are `null` when the page has no version of that kind.',
                '`user` is the staff member who saved the version or caused the event, or `null` if that account no longer exists.',
                '`recent_activity[].action` is one of `draft_saved`, `published`, `unpublished`, `restored`.',
            ],
        ],
        'api.v1.staff.pages.versions' => [
            'summary' => 'List a page\'s versions',
            'description' => 'The page\'s 25 most recent versions (every draft save and every publish creates one) and its 25 most recent editing events, newest first. Use a version `id` with the restore endpoint.',
            'path' => $pageId,
            'response' => [
                'data' => [
                    'versions' => [$draftVersion, $version],
                    'activity' => [$activity],
                ],
            ],
            'errors' => ['404' => $notFound],
            'notes' => ['This list is not paginated; older versions than the latest 25 cannot be reached through the API.'],
        ],
        'api.v1.staff.pages.store' => [
            'summary' => 'Create a custom page',
            'description' => 'Creates a page with an empty draft. It is not visible to visitors until you publish content for it.',
            'body' => [
                'title' => ['type' => 'string', 'required' => true, 'description' => 'Page title, at most 255 characters.', 'example' => 'New member guide'],
                'slug' => ['type' => 'string', 'required' => true, 'description' => 'The last part of the page address: lowercase letters, digits and single hyphens, at most 100 characters. Must not be in use. Uppercase letters are lowered for you.', 'example' => 'new-member-guide'],
                'audience' => ['type' => 'string', 'required' => true, 'description' => 'Who may read the page once it is live.', 'enum' => ['public', 'member'], 'example' => 'member'],
                'description' => ['type' => 'string', 'description' => 'Short description for search engines and link previews, at most 320 characters.', 'example' => 'What to do in your first week.'],
            ],
            'response' => ['data' => [
                ...$page,
                'id' => 8,
                'status' => 'draft',
                'status_label' => 'Never published',
                'is_live' => false,
                'published_metadata' => null,
                'draft' => '',
                'published' => null,
            ]],
            'errors' => ['422' => 'A field is missing or invalid, the slug is already taken, or the slug is `apply` ("The apply slug is reserved for the application page.").'],
            'notes' => ['The slug cannot be changed afterwards.'],
        ],
        'api.v1.staff.pages.draft' => [
            'summary' => 'Save a page draft',
            'description' => 'Stores the content as the page\'s draft and records a new draft version. The live page does not change.',
            'path' => $pageId,
            'body' => [
                ...$contentBody,
                'metadata' => ['type' => 'object', 'description' => 'Optional free-form details to keep with the editing event (for example which tool saved the draft). Shown back in the page\'s activity.'],
            ],
            'response_status' => 200,
            'response' => [
                'data' => [
                    'version' => $draftVersion,
                    'page' => [...$page, 'status' => 'draft', 'status_label' => 'Live with unpublished changes'],
                ],
            ],
            'errors' => ['404' => $notFound, '422' => '`content` is missing, or `page_metadata` is incomplete or invalid.'],
            'notes' => [
                $sanitizing,
                '`version.content` and `page.draft` are the cleaned HTML. Compare it with what you sent if you need to know whether anything was removed.',
            ],
        ],
        'api.v1.staff.pages.publish' => [
            'summary' => 'Publish a page',
            'description' => 'Makes the content the live page straight away, also stores it as the draft, and records a new published version.',
            'path' => $pageId,
            'body' => $contentBody,
            'response_status' => 200,
            'response' => [
                'data' => [
                    'html' => '<h2>Welcome</h2><p>Start by joining Discord.</p>',
                    'version' => $version,
                    'page' => $page,
                ],
            ],
            'errors' => ['404' => $notFound, '422' => '`content` is missing, or `page_metadata` is incomplete or invalid.'],
            'notes' => [
                $sanitizing,
                'You always send the content to publish; there is no "publish the saved draft" shortcut. To publish the current draft, read the page and send its `draft` back as `content`.',
                '`html` is the HTML visitors now get.',
            ],
        ],
        'api.v1.staff.pages.unpublish' => [
            'summary' => 'Unpublish a page',
            'description' => 'Takes the page off the live site. Its draft, versions and history are kept, so it can be published again later.',
            'path' => $pageId,
            'response_status' => 200,
            'response' => [
                'data' => [
                    'page' => [...$page, 'status' => 'draft', 'status_label' => 'Unpublished', 'is_live' => false, 'published_metadata' => null, 'published' => null],
                ],
            ],
            'errors' => [
                '404' => $notFound,
                '422' => 'The page is the special `apply` page, which cannot be unpublished (`code` is `special_page`).',
            ],
            'notes' => ['Unpublishing a page that is not live is harmless and still answers 200.'],
        ],
        'api.v1.staff.pages.restore' => [
            'summary' => 'Restore an earlier version',
            'description' => 'Brings back the content and page details of one of the page\'s earlier versions, either as the new draft (the default) or published straight away. Either way a new version is recorded; the old one is left untouched.',
            'path' => $pageId,
            'body' => [
                'version_id' => ['type' => 'integer', 'required' => true, 'description' => 'A version `id` from this page\'s version list.', 'example' => 58],
                'publish' => ['type' => 'boolean', 'description' => 'Send `true` to make the restored content live immediately instead of saving it as a draft.', 'default' => false],
            ],
            'response_status' => 200,
            'response' => [
                'data' => [
                    'published' => false,
                    'html' => null,
                    'content' => '<h2>Welcome</h2><p>Start by joining Discord.</p>',
                    'version' => $draftVersion,
                    'page' => [...$page, 'status' => 'draft', 'status_label' => 'Live with unpublished changes'],
                ],
            ],
            'errors' => [
                '404' => 'No page has that ID, or the version belongs to a different page.',
                '422' => '`version_id` is missing or no version has that ID.',
            ],
            'notes' => [
                '`content` is the restored HTML. `html` is the HTML visitors now get when `publish` was true, and `null` otherwise.',
                'Old content is cleaned again with the current allowlist when it is restored, so it can differ slightly from the stored version.',
            ],
        ],
    ],
];
