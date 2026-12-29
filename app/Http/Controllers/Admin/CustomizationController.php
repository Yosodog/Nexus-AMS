<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\ApplyPageController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Customization\CustomizationDraftRequest;
use App\Http\Requests\Admin\Customization\CustomizationPageRequest;
use App\Http\Requests\Admin\Customization\CustomizationPreviewRequest;
use App\Http\Requests\Admin\Customization\CustomizationPublishRequest;
use App\Http\Requests\Admin\Customization\CustomizationRestoreRequest;
use App\Http\Requests\Admin\Customization\CustomizationUnpublishRequest;
use App\Models\Page;
use App\Models\PageActivityLog;
use App\Models\PageVersion;
use App\Services\PageEditorService;
use App\Services\PagePublisher;
use App\Services\PageRenderer;
use App\Services\SeoService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

/**
 * Handle administrative customization workflows for CMS-driven pages.
 */
class CustomizationController extends Controller
{
    public function __construct(
        private readonly PagePublisher $publisher,
        private readonly PageRenderer $renderer,
        private readonly ApplyPageController $applyPageController,
        private readonly SeoService $seoService,
        private readonly PageEditorService $editor,
    ) {}

    /**
     * Display the list of managed pages.
     */
    public function index(): View
    {
        $this->authorize('manage-custom-pages');

        $pages = $this->editor->pages();

        return view('admin.customization.index', [
            'pages' => $pages,
            'pageStates' => $pages->mapWithKeys(fn (Page $page): array => [
                $page->id => $this->serializePageState($page),
            ]),
        ]);
    }

    /**
     * Render the new page form.
     */
    public function create(): View
    {
        $this->authorize('manage-custom-pages');

        return view('admin.customization.create');
    }

    /**
     * Create a page with an initial draft and open it in the editor.
     */
    public function store(CustomizationPageRequest $request): RedirectResponse
    {
        $this->authorize('manage-custom-pages');

        $page = $this->editor->create($request->slug(), $request->pageMetadata(), $request->user());

        return redirect()
            ->route('admin.customization.edit', $page)
            ->with('status', 'Page created as a draft.');
    }

    /**
     * Render the editor UI for a specific page.
     */
    public function edit(Page $page): View
    {
        $this->authorize('manage-custom-pages');

        $pages = Page::query()->orderBy('slug')->get(['id', 'slug', 'status', 'draft_metadata', 'published_metadata']);
        $latestDraft = $this->editor->latestDraft($page);
        $latestPublished = $this->editor->latestPublished($page);
        $recentActivity = $this->editor->recentActivity($page, PageEditorService::RECENT_ACTIVITY_LIMIT);

        return view('admin.customization.edit', [
            'page' => $page,
            'pages' => $pages,
            'latestDraft' => $latestDraft,
            'latestPublished' => $latestPublished,
            'recentActivity' => $recentActivity,
            'pageMetadata' => $this->pageMetadata($page),
            'pageState' => $this->serializePageState($page),
        ]);
    }

    /**
     * Produce a non-persistent preview of a page draft.
     */
    public function preview(CustomizationPreviewRequest $request, Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        $content = $this->publisher->normalizeContent($request->content());
        $html = $this->renderer->render($content);

        if ($page->slug === 'apply') {
            $document = $this->applyPageController->preview($request, $html)->render();
        } else {
            $metadata = $request->pageMetadata()
                ?? $this->pageMetadata($page)
                ?? ['title' => Str::headline($page->slug), 'description' => null, 'audience' => 'public'];
            $previewPage = clone $page;
            $previewPage->published_metadata = $metadata;

            $document = view('pages.show', [
                'title' => $metadata['title'],
                'content' => $html,
                'pageLayout' => $metadata['audience'] === 'member' ? 'layouts.main' : 'layouts.public',
                'seo' => $metadata['audience'] === 'public' ? $this->seoService->pageMetadata($previewPage) : null,
            ])->render();
        }

        return response()->json([
            'html' => $html,
            'document' => $document,
        ]);
    }

    /**
     * Persist the submitted draft content without publishing it.
     */
    public function saveDraft(CustomizationDraftRequest $request, Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        $version = $this->editor->saveDraft(
            $page,
            $request->content(),
            $request->user(),
            $request->metadata(),
            $request->pageMetadata(),
        );

        return response()->json([
            'version' => $this->serializeVersion($version),
            'page' => $this->serializePageState($page->refresh()),
        ]);
    }

    /**
     * Publish the current draft and cache the rendered HTML.
     */
    public function publish(CustomizationPublishRequest $request, Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        $published = $this->editor->publish($page, $request->content(), $request->user(), $request->pageMetadata());

        return response()->json([
            'html' => $published['html'],
            'version' => $this->serializeVersion($published['version']),
            'page' => $this->serializePageState($page->refresh()),
        ]);
    }

    /**
     * Return recent versions and activity logs for audit purposes.
     */
    public function versions(Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        $versions = $this->editor->recentVersions($page);
        $activity = $this->editor->recentActivity($page);

        return response()->json([
            'versions' => $versions->map(fn (PageVersion $version) => $this->serializeVersion($version))->all(),
            'activity' => $activity->map(fn (PageActivityLog $log) => $this->serializeActivity($log))->all(),
        ]);
    }

    /**
     * Remove a page from the live site while retaining its content and history.
     */
    public function unpublish(CustomizationUnpublishRequest $request, Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        if (! $this->editor->canUnpublish($page)) {
            return response()->json([
                'message' => PageEditorService::SPECIAL_PAGE_CANNOT_BE_UNPUBLISHED,
            ], 422);
        }

        $this->editor->unpublish($page, $request->user());

        return response()->json([
            'page' => $this->serializePageState($page->refresh()),
        ]);
    }

    /**
     * Restore a historical version either as a draft or a published revision.
     */
    public function restore(CustomizationRestoreRequest $request, Page $page): JsonResponse
    {
        $this->authorize('manage-custom-pages');

        $restored = $this->editor->restore($page, $request->versionId(), $request->shouldPublish(), $request->user());

        return response()->json(array_filter([
            'html' => $restored['html'],
            'content' => $restored['content'],
            'version' => $this->serializeVersion($restored['version']),
            'page' => $this->serializePageState($page->refresh()),
        ], fn ($value) => $value !== null));
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeVersion(PageVersion $version): array
    {
        return [
            'id' => $version->id,
            'status' => $version->status,
            'editor_state' => $version->editor_state,
            'content' => $version->editor_state,
            'created_at' => $version->created_at?->toIso8601String(),
            'published_at' => $version->published_at?->toIso8601String(),
            'page_metadata' => $version->page_metadata,
            'user' => $version->user?->only(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeActivity(PageActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'metadata' => $log->metadata,
            'created_at' => $log->created_at?->toIso8601String(),
            'user' => $log->user?->only(['id', 'name']),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializePageState(Page $page): array
    {
        $pageMetadata = $this->pageMetadata($page);

        return [
            'id' => $page->id,
            'slug' => $page->slug,
            'status' => $page->status,
            'status_label' => $this->editor->statusLabel($page),
            'is_live' => $this->editor->isLive($page),
            'is_special' => $this->editor->isSpecial($page),
            'draft_metadata' => $this->editor->attributeArray($page, 'draft_metadata'),
            'published_metadata' => $this->editor->attributeArray($page, 'published_metadata'),
            'page_metadata' => $pageMetadata,
            'draft' => $page->draft,
            'published' => $page->published,
        ];
    }

    /**
     * @return array{title: string, description: string|null, audience: string}|null
     */
    private function pageMetadata(Page $page): ?array
    {
        return $this->editor->pageMetadata($page);
    }
}
