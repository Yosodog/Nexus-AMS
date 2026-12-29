<?php

namespace Tests\Feature\API\V1\Staff\Content;

use App\Models\Page;
use App\Models\PageActivityLog;
use App\Models\PageVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class PagesApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const READ = ['staff-content:read'];

    private const WRITE = ['staff-content:write'];

    private const XSS_PAYLOAD = <<<'HTML'
        <p onclick="alert(1)">Safe</p>
        <script>alert("xss")</script>
        <img src="javascript:alert(1)" onerror="alert(1)">
        <img src="https://example.com/a.png" onerror="alert(2)" alt="ok">
        <a href="javascript:alert(3)">link</a>
        <iframe src="https://evil.example/embed"></iframe>
        <style>body { display: none }</style>
    HTML;

    public function test_pages_are_listed_by_slug_with_their_state(): void
    {
        $editor = $this->editor();
        Page::query()->delete();
        $guide = $this->page('guide', ['title' => 'Guide', 'description' => 'How we work.', 'audience' => 'member']);
        $guide->publish('<p>Live guide</p>', '<p>Live guide</p>', $editor);
        $about = $this->page('about-us', ['title' => 'About us', 'description' => null, 'audience' => 'public']);

        $response = $this->withApiToken($editor, self::READ)
            ->getJson('/api/v1/admin/pages')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.slug', 'about-us')
            ->assertJsonPath('data.0.status_label', 'Never published')
            ->assertJsonPath('data.0.is_live', false);

        $this->assertSame([
            'id' => $guide->id,
            'slug' => 'guide',
            'status' => 'published',
            'status_label' => 'Live',
            'is_live' => true,
            'is_special' => false,
            'page_metadata' => ['title' => 'Guide', 'description' => 'How we work.', 'audience' => 'member'],
            'draft_metadata' => ['title' => 'Guide', 'description' => 'How we work.', 'audience' => 'member'],
            'published_metadata' => ['title' => 'Guide', 'description' => 'How we work.', 'audience' => 'member'],
            'draft' => '<p>Live guide</p>',
            'published' => '<p>Live guide</p>',
            'created_at' => $guide->created_at->toIso8601String(),
            'updated_at' => $guide->fresh()->updated_at->toIso8601String(),
        ], $response->json('data.1'));

        $this->assertNotNull($about);
    }

    public function test_one_page_is_returned_with_its_latest_versions_and_recent_activity(): void
    {
        $editor = $this->editor();
        $page = $this->page('guide', ['title' => 'Guide', 'description' => null, 'audience' => 'public']);
        $published = $page->publish('<p>First</p>', '<p>First</p>', $editor);
        $draft = $page->saveDraft('<p>Second</p>', $editor);

        $this->withApiToken($editor, self::READ)
            ->getJson("/api/v1/admin/pages/{$page->id}")
            ->assertOk()
            ->assertJsonPath('data.page.id', $page->id)
            ->assertJsonPath('data.page.status', 'draft')
            ->assertJsonPath('data.page.status_label', 'Live with unpublished changes')
            ->assertJsonPath('data.page.draft', '<p>Second</p>')
            ->assertJsonPath('data.page.published', '<p>First</p>')
            ->assertJsonPath('data.latest_draft', [
                'id' => $draft->id,
                'status' => 'draft',
                'content' => '<p>Second</p>',
                'page_metadata' => ['title' => 'Guide', 'description' => null, 'audience' => 'public'],
                'created_at' => $draft->created_at->toIso8601String(),
                'published_at' => null,
                'user' => ['id' => $editor->id, 'name' => $editor->name],
            ])
            ->assertJsonPath('data.latest_published.id', $published->id)
            ->assertJsonPath('data.latest_published.content', '<p>First</p>')
            ->assertJsonCount(2, 'data.recent_activity')
            ->assertJsonStructure(['data' => ['recent_activity' => [['id', 'action', 'metadata', 'created_at', 'user' => ['id', 'name']]]]])
            ->assertJsonMissingPath('data.latest_draft.user.email')
            ->assertJsonMissingPath('data.page.cached_html');

        $this->withApiToken($editor, self::READ)
            ->getJson("/api/v1/admin/pages/{$page->id}/versions")
            ->assertOk()
            ->assertJsonCount(2, 'data.versions')
            ->assertJsonCount(2, 'data.activity')
            ->assertJsonMissingPath('data.versions.0.user.email');

        $this->withApiToken($editor, self::READ)->getJson('/api/v1/admin/pages/999999')->assertNotFound();
    }

    public function test_pages_need_the_scope_an_administrator_and_the_custom_pages_permission(): void
    {
        $editor = $this->editor();
        $page = $this->page('guide');

        $reads = ['/api/v1/admin/pages', "/api/v1/admin/pages/{$page->id}", "/api/v1/admin/pages/{$page->id}/versions"];
        $writes = [
            '/api/v1/admin/pages',
            "/api/v1/admin/pages/{$page->id}/draft",
            "/api/v1/admin/pages/{$page->id}/publish",
            "/api/v1/admin/pages/{$page->id}/unpublish",
            "/api/v1/admin/pages/{$page->id}/restore",
        ];

        foreach ($reads as $path) {
            $this->withApiToken($editor, ['staff-oversight:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-content:read');
            $this->withApiToken($this->createVerifiedUser(), self::READ)->getJson($path)->assertForbidden();
            $this->withApiToken($this->createVerifiedAdmin(), self::READ)->getJson($path)->assertForbidden();
        }

        foreach ($writes as $path) {
            $this->withApiToken($editor, self::READ)
                ->postJson($path, ['content' => '<p>Nope</p>'])
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-content:write');
            $this->withApiToken($this->createVerifiedUser(), self::WRITE)->postJson($path, ['content' => '<p>Nope</p>'])->assertForbidden();
            $this->withApiToken($this->createVerifiedAdmin(), self::WRITE)->postJson($path, ['content' => '<p>Nope</p>'])->assertForbidden();
        }

        $this->assertSame('', $page->fresh()->draft);
        $this->assertSame(1, Page::query()->where('slug', 'guide')->count());
        $this->assertSame(0, PageVersion::query()->count());
    }

    public function test_a_page_is_created_with_a_blank_draft(): void
    {
        $editor = $this->editor();

        $response = $this->withApiToken($editor, self::WRITE)
            ->postJson('/api/v1/admin/pages', [
                'title' => ' About the alliance ',
                'slug' => ' About-Us ',
                'description' => 'Learn about our alliance.',
                'audience' => 'public',
            ])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'about-us')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.status_label', 'Never published')
            ->assertJsonPath('data.draft', '')
            ->assertJsonPath('data.published', null)
            ->assertJsonPath('data.page_metadata', [
                'title' => 'About the alliance',
                'description' => 'Learn about our alliance.',
                'audience' => 'public',
            ]);

        $page = Page::query()->findOrFail($response->json('data.id'));

        $this->assertDatabaseHas('page_versions', ['page_id' => $page->id, 'status' => 'draft', 'user_id' => $editor->id]);
        $this->assertSame(
            ['origin' => 'api-create'],
            collect($page->activityLogs()->sole()->metadata)->only('origin')->all(),
        );
    }

    public function test_create_rejects_reserved_duplicate_and_malformed_slugs(): void
    {
        $token = $this->createApiToken($this->editor(), self::WRITE);
        $this->page('existing-page');
        $payload = ['title' => 'Page', 'audience' => 'public'];

        $this->withPlainApiToken($token)->postJson('/api/v1/admin/pages', [...$payload, 'slug' => 'apply'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['slug' => 'The apply slug is reserved for the application page.']);
        $this->withPlainApiToken($token)->postJson('/api/v1/admin/pages', [...$payload, 'slug' => 'existing-page'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
        $this->withPlainApiToken($token)->postJson('/api/v1/admin/pages', [...$payload, 'slug' => 'not a slug!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('slug');
        $this->withPlainApiToken($token)->postJson('/api/v1/admin/pages', ['slug' => 'fine', 'audience' => 'staff'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'audience']);

        $this->assertSame(1, Page::query()->whereIn('slug', ['existing-page', 'fine', 'not a slug!'])->count());
    }

    public function test_a_draft_sent_through_the_api_is_stored_sanitized_exactly_like_the_admin_editor(): void
    {
        $editor = $this->editor();
        $webPage = $this->page('web-page');
        $apiPage = $this->page('api-page');

        $this->actingAs($editor, 'web')
            ->postJson(route('admin.customization.draft', $webPage), ['content' => self::XSS_PAYLOAD])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $response = $this->flushHeaders()
            ->withApiToken($editor, self::WRITE)
            ->postJson("/api/v1/admin/pages/{$apiPage->id}/draft", ['content' => self::XSS_PAYLOAD])
            ->assertOk()
            ->assertJsonPath('data.version.status', 'draft')
            ->assertJsonPath('data.page.status', 'draft');

        $storedByWeb = (string) DB::table('pages')->where('id', $webPage->id)->value('draft');
        $storedByApi = (string) DB::table('pages')->where('id', $apiPage->id)->value('draft');
        $versionByWeb = (string) DB::table('page_versions')->where('page_id', $webPage->id)->value('editor_state');
        $versionByApi = (string) DB::table('page_versions')->where('page_id', $apiPage->id)->value('editor_state');

        $this->assertSame($storedByWeb, $storedByApi);
        $this->assertSame($versionByWeb, $versionByApi);

        foreach ([$storedByApi, $versionByApi, (string) $response->json('data.version.content'), (string) $response->json('data.page.draft')] as $html) {
            $this->assertStringContainsString('<p>Safe</p>', $html);
            $this->assertStringContainsString('example.com', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('alert(', $html);
            $this->assertStringNotContainsString('onclick', $html);
            $this->assertStringNotContainsString('onerror', $html);
            $this->assertStringNotContainsString('javascript:', $html);
            $this->assertStringNotContainsString('<iframe', $html);
            $this->assertStringNotContainsString('<style', $html);
        }
    }

    public function test_publishing_through_the_api_stores_and_serves_sanitized_html_exactly_like_the_admin_editor(): void
    {
        $editor = $this->editor();
        $metadata = ['title' => 'Guide', 'description' => 'How we work.', 'audience' => 'public'];
        $webPage = $this->page('web-page');
        $apiPage = $this->page('api-page');

        $this->actingAs($editor, 'web')
            ->postJson(route('admin.customization.publish', $webPage), ['content' => self::XSS_PAYLOAD, 'page_metadata' => $metadata])
            ->assertOk();

        $this->app['auth']->forgetGuards();
        $response = $this->flushHeaders()
            ->withApiToken($editor, self::WRITE)
            ->postJson("/api/v1/admin/pages/{$apiPage->id}/publish", ['content' => self::XSS_PAYLOAD, 'page_metadata' => $metadata])
            ->assertOk()
            ->assertJsonPath('data.version.status', 'published')
            ->assertJsonPath('data.page.status', 'published')
            ->assertJsonPath('data.page.status_label', 'Live')
            ->assertJsonPath('data.page.is_live', true)
            ->assertJsonPath('data.page.published_metadata', $metadata);

        foreach (['draft', 'published', 'cached_html'] as $column) {
            $this->assertSame(
                (string) DB::table('pages')->where('id', $webPage->id)->value($column),
                (string) DB::table('pages')->where('id', $apiPage->id)->value($column),
                "The API stored a different [{$column}] than the admin editor.",
            );
        }

        $stored = DB::table('pages')->where('id', $apiPage->id)->first();
        $served = (string) Cache::get($apiPage->fresh()->cacheKey());

        foreach ([(string) $stored->published, (string) $stored->cached_html, $served, (string) $response->json('data.html')] as $html) {
            $this->assertStringContainsString('<p>Safe</p>', $html);
            $this->assertStringNotContainsString('<script', $html);
            $this->assertStringNotContainsString('alert(', $html);
            $this->assertStringNotContainsString('onerror', $html);
            $this->assertStringNotContainsString('javascript:', $html);
        }

        $this->app['auth']->forgetGuards();
        $this->flushHeaders()
            ->get(route('pages.show', ['slug' => 'api-page']))
            ->assertOk()
            ->assertSee('<p>Safe</p>', false)
            ->assertDontSee('alert(', false)
            ->assertDontSee('onerror', false);
    }

    public function test_draft_and_publish_validate_content_and_page_details(): void
    {
        $token = $this->createApiToken($this->editor(), self::WRITE);
        $page = $this->page('guide');

        foreach (['draft', 'publish'] as $action) {
            $this->withPlainApiToken($token)
                ->postJson("/api/v1/admin/pages/{$page->id}/{$action}", [])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('content');

            $this->withPlainApiToken($token)
                ->postJson("/api/v1/admin/pages/{$page->id}/{$action}", [
                    'content' => '<p>Hello</p>',
                    'page_metadata' => ['title' => str_repeat('a', 256), 'audience' => 'staff'],
                ])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['page_metadata.title', 'page_metadata.audience']);
        }

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/pages/999999/draft', ['content' => '<p>Hello</p>'])
            ->assertNotFound();

        $this->assertSame(0, PageVersion::query()->where('page_id', $page->id)->count());
    }

    public function test_a_page_is_unpublished_but_the_special_apply_page_cannot_be(): void
    {
        $editor = $this->editor();
        $token = $this->createApiToken($editor, self::WRITE);
        $page = $this->page('guide');
        $page->publish('<p>Live</p>', '<p>Live</p>', $editor);
        $apply = Page::query()->firstOrCreate(['slug' => 'apply'], ['status' => Page::STATUS_DRAFT]);
        $apply->publish('<p>Apply here</p>', '<p>Apply here</p>', $editor);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/unpublish")
            ->assertOk()
            ->assertJsonPath('data.page.status', 'draft')
            ->assertJsonPath('data.page.status_label', 'Unpublished')
            ->assertJsonPath('data.page.is_live', false)
            ->assertJsonPath('data.page.published', null)
            ->assertJsonPath('data.page.draft', '<p>Live</p>');

        $this->assertDatabaseHas('page_activity_logs', [
            'page_id' => $page->id,
            'action' => PageActivityLog::ACTION_UNPUBLISHED,
            'user_id' => $editor->id,
        ]);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$apply->id}/unpublish")
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'The special apply page cannot be unpublished.',
                'code' => 'special_page',
            ]);

        $this->assertTrue($apply->fresh()->hasPublishedContent());
    }

    public function test_an_earlier_version_is_restored_as_a_draft_or_published(): void
    {
        $editor = $this->editor();
        $token = $this->createApiToken($editor, self::WRITE);
        $page = $this->page('guide', ['title' => 'Guide', 'description' => null, 'audience' => 'public']);
        $first = $page->saveDraft('<p>First</p>', $editor);
        $page->publish('<p>Second</p>', '<p>Second</p>', $editor);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", ['version_id' => $first->id])
            ->assertOk()
            ->assertJsonPath('data.published', false)
            ->assertJsonPath('data.html', null)
            ->assertJsonPath('data.content', '<p>First</p>')
            ->assertJsonPath('data.version.status', 'draft')
            ->assertJsonPath('data.page.draft', '<p>First</p>')
            ->assertJsonPath('data.page.published', '<p>Second</p>')
            ->assertJsonPath('data.page.status_label', 'Live with unpublished changes');

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", ['version_id' => $first->id, 'publish' => true])
            ->assertOk()
            ->assertJsonPath('data.published', true)
            ->assertJsonPath('data.html', '<p>First</p>')
            ->assertJsonPath('data.version.status', 'published')
            ->assertJsonPath('data.page.published', '<p>First</p>')
            ->assertJsonPath('data.page.status_label', 'Live');

        $this->assertSame(2, $page->activityLogs()->where('action', PageActivityLog::ACTION_RESTORED)->count());
    }

    public function test_restoring_re_sanitizes_old_content_and_refuses_another_pages_version(): void
    {
        $editor = $this->editor();
        $token = $this->createApiToken($editor, self::WRITE);
        $page = $this->page('guide');
        $otherPage = $this->page('other');
        $foreign = $otherPage->saveDraft('<p>Other page</p>', $editor);
        $legacy = $page->saveDraft('<p>Old</p>', $editor);
        DB::table('page_versions')->where('id', $legacy->id)->update([
            'editor_state' => json_encode(['html' => '<p>Old</p><script>alert("stored")</script><img src="x" onerror="alert(1)">']),
        ]);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", ['version_id' => $legacy->id, 'publish' => true])
            ->assertOk()
            ->assertJsonPath('data.html', '<p>Old</p>')
            ->assertJsonPath('data.page.published', '<p>Old</p>');

        $this->assertSame('<p>Old</p>', (string) DB::table('pages')->where('id', $page->id)->value('cached_html'));
        $this->assertStringNotContainsString('script', (string) DB::table('pages')->where('id', $page->id)->value('published'));

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", ['version_id' => $foreign->id])
            ->assertNotFound();
        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", ['version_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_id');
        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/pages/{$page->id}/restore", [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('version_id');

        $this->assertSame('<p>Old</p>', $page->fresh()->draft);
    }

    public function test_every_page_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.pages.');
    }

    private function editor(): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), ['manage-custom-pages']);
    }

    /**
     * @param  array{title: string, description: string|null, audience: string}|null  $metadata
     */
    private function page(string $slug, ?array $metadata = null): Page
    {
        return Page::query()->create([
            'slug' => $slug,
            'status' => Page::STATUS_DRAFT,
            'draft' => '',
            'draft_metadata' => $metadata,
        ]);
    }
}
