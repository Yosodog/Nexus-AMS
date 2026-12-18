<?php

namespace App\Services;

use App\Models\Page;
use App\Models\PageActivityLog;
use App\Models\PageVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The custom page editing workflow: create, save a draft, publish, unpublish, restore and
 * read history. The admin editor and the public API both go through here, so submitted HTML
 * always passes the same server-side allowlist before it is stored.
 */
class PageEditorService
{
    public const SPECIAL_SLUG = 'apply';

    public const SPECIAL_PAGE_CANNOT_BE_UNPUBLISHED = 'The special apply page cannot be unpublished.';

    public const HISTORY_LIMIT = 25;

    public const RECENT_ACTIVITY_LIMIT = 10;

    public function __construct(
        private readonly PagePublisher $publisher,
        private readonly PageRenderer $renderer,
    ) {}

    /**
     * Every managed page with its latest published version, by slug.
     *
     * @return Collection<int, Page>
     */
    public function pages(): Collection
    {
        return $this->pagesQuery()->get();
    }

    /**
     * @return Builder<Page>
     */
    public function pagesQuery(): Builder
    {
        return Page::query()
            ->with(['latestPublishedVersion.user'])
            ->orderBy('slug');
    }

    /**
     * Create a page with an initial blank draft.
     *
     * @param  array{title: string, description: string|null, audience: string}  $pageMetadata
     */
    public function create(string $slug, array $pageMetadata, User $user, string $origin = 'admin-create'): Page
    {
        $page = Page::query()->create([
            'slug' => $slug,
            'status' => Page::STATUS_DRAFT,
            'draft' => '',
            'draft_metadata' => $pageMetadata,
        ]);

        $this->publisher->saveDraft($page, '', $user, [
            'origin' => $origin,
        ], $pageMetadata);

        return $page;
    }

    /**
     * Sanitize the submitted content and store it as the page's draft.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array{title: string, description: string|null, audience: string}|null  $pageMetadata
     */
    public function saveDraft(Page $page, string $content, User $user, array $metadata = [], ?array $pageMetadata = null): PageVersion
    {
        return $this->publisher->saveDraft(
            $page,
            $this->publisher->normalizeContent($content),
            $user,
            $metadata,
            $pageMetadata,
        );
    }

    /**
     * Sanitize the submitted content, publish it and cache the rendered HTML.
     *
     * @param  array{title: string, description: string|null, audience: string}|null  $pageMetadata
     * @return array{version: PageVersion, html: string}
     */
    public function publish(Page $page, string $content, User $user, ?array $pageMetadata = null): array
    {
        $content = $this->publisher->normalizeContent($content);
        $html = $this->renderer->render($content);

        return [
            'version' => $this->publisher->publish($page, $content, $html, $user, null, $pageMetadata),
            'html' => $html,
        ];
    }

    public function canUnpublish(Page $page): bool
    {
        return ! $this->isSpecial($page);
    }

    /**
     * Take the page off the live site while keeping its content and history.
     */
    public function unpublish(Page $page, ?User $user): void
    {
        $page->unpublish($user);
    }

    /**
     * Restore one of the page's own versions as a new draft, or publish it straight away.
     *
     * @return array{version: PageVersion, html: string|null, content: string}
     */
    public function restore(Page $page, int $versionId, bool $publish, User $user): array
    {
        $sourceVersion = $page->versions()->findOrFail($versionId);
        $content = $this->publisher->normalizeContent($sourceVersion->editor_state ?? '');

        if ($publish) {
            $html = $this->renderer->render($content);
            $restoredVersion = $this->publisher->publish(
                $page,
                $content,
                $html,
                $user,
                null,
                $sourceVersion->page_metadata,
            );
        } else {
            $restoredVersion = $this->publisher->saveDraft(
                $page,
                $content,
                $user,
                [
                    'restored_from_version' => $sourceVersion->id,
                ],
                $sourceVersion->page_metadata,
            );
            $html = null;
        }

        $page->activityLogs()->create([
            'action' => PageActivityLog::ACTION_RESTORED,
            'user_id' => $user->id,
            'metadata' => array_filter([
                'source_version_id' => $sourceVersion->id,
                'restored_version_id' => $restoredVersion->id,
                'published' => $publish,
            ]),
        ]);

        return [
            'version' => $restoredVersion,
            'html' => $html,
            'content' => $content,
        ];
    }

    /**
     * The page's most recent versions, newest first.
     *
     * @return Collection<int, PageVersion>
     */
    public function recentVersions(Page $page, int $limit = self::HISTORY_LIMIT): Collection
    {
        return $page->versions()->with('user')->latest('created_at')->limit($limit)->get();
    }

    /**
     * The page's most recent editor activity, newest first.
     *
     * @return Collection<int, PageActivityLog>
     */
    public function recentActivity(Page $page, int $limit = self::HISTORY_LIMIT): Collection
    {
        return $page->activityLogs()->with('user')->latest('created_at')->limit($limit)->get();
    }

    public function latestDraft(Page $page): ?PageVersion
    {
        return $page->versions()
            ->with('user')
            ->where('status', PageVersion::STATUS_DRAFT)
            ->latest('created_at')
            ->first();
    }

    public function latestPublished(Page $page): ?PageVersion
    {
        return $page->latestPublishedVersion()->with('user')->first();
    }

    /**
     * The title, description and audience the editor shows: the draft's, falling back to the published ones.
     * The special apply page has none.
     *
     * @return array{title: string, description: string|null, audience: string}|null
     */
    public function pageMetadata(Page $page): ?array
    {
        $draftMetadata = $this->attributeArray($page, 'draft_metadata');
        $publishedMetadata = $this->attributeArray($page, 'published_metadata');
        $metadata = $draftMetadata ?: $publishedMetadata;

        if ($this->isSpecial($page) || $metadata === []) {
            return null;
        }

        return [
            'title' => (string) ($metadata['title'] ?? ''),
            'description' => isset($metadata['description']) && $metadata['description'] !== ''
                ? (string) $metadata['description']
                : null,
            'audience' => (string) ($metadata['audience'] ?? 'public'),
        ];
    }

    public function statusLabel(Page $page): string
    {
        if ($this->isLive($page)) {
            return $page->status === Page::STATUS_PUBLISHED
                ? 'Live'
                : 'Live with unpublished changes';
        }

        return $this->hasBeenPublished($page)
            ? 'Unpublished'
            : 'Never published';
    }

    public function isLive(Page $page): bool
    {
        return $page->hasPublishedContent();
    }

    public function isSpecial(Page $page): bool
    {
        return $page->slug === self::SPECIAL_SLUG;
    }

    /**
     * @return array<string, mixed>
     */
    public function attributeArray(Page $page, string $attribute): array
    {
        $value = $page->getAttribute($attribute);

        return is_array($value) ? $value : [];
    }

    private function hasBeenPublished(Page $page): bool
    {
        return $page->relationLoaded('latestPublishedVersion')
            ? $page->latestPublishedVersion !== null
            : $page->latestPublishedVersion()->exists();
    }
}
