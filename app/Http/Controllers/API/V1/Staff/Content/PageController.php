<?php

namespace App\Http\Controllers\API\V1\Staff\Content;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\Customization\CustomizationDraftRequest;
use App\Http\Requests\Admin\Customization\CustomizationPageRequest;
use App\Http\Requests\Admin\Customization\CustomizationPublishRequest;
use App\Http\Requests\Admin\Customization\CustomizationRestoreRequest;
use App\Http\Requests\Admin\Customization\CustomizationUnpublishRequest;
use App\Http\Resources\API\V1\Staff\Content\PageActivityResource;
use App\Http\Resources\API\V1\Staff\Content\PageResource;
use App\Http\Resources\API\V1\Staff\Content\PageVersionResource;
use App\Models\Page;
use App\Models\PageVersion;
use App\Services\PageEditorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PageController extends ApiController
{
    public function __construct(private readonly PageEditorService $editor) {}

    /**
     * Every custom page, by slug.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PageResource::collection($this->editor->pagesQuery()->paginate($this->perPage($request)));
    }

    /**
     * One page with its latest draft, latest published version and recent editing activity.
     */
    public function show(Page $page): JsonResponse
    {
        return $this->ok([
            'page' => new PageResource($page),
            'latest_draft' => $this->version($this->editor->latestDraft($page)),
            'latest_published' => $this->version($this->editor->latestPublished($page)),
            'recent_activity' => PageActivityResource::collection(
                $this->editor->recentActivity($page, PageEditorService::RECENT_ACTIVITY_LIMIT),
            ),
        ]);
    }

    /**
     * The page's most recent versions and editing activity.
     */
    public function versions(Page $page): JsonResponse
    {
        return $this->ok([
            'versions' => PageVersionResource::collection($this->editor->recentVersions($page)),
            'activity' => PageActivityResource::collection($this->editor->recentActivity($page)),
        ]);
    }

    /**
     * Create a page with a blank draft.
     */
    public function store(CustomizationPageRequest $request): JsonResponse
    {
        $page = $this->editor->create(
            $request->slug(),
            $request->pageMetadata(),
            $this->apiUser($request),
            'api-create',
        );

        return $this->created(new PageResource($page->refresh()));
    }

    /**
     * Save sanitized content as the page's draft without publishing it.
     */
    public function saveDraft(CustomizationDraftRequest $request, Page $page): JsonResponse
    {
        $version = $this->editor->saveDraft(
            $page,
            $request->content(),
            $this->apiUser($request),
            $request->metadata(),
            $request->pageMetadata(),
        );

        return $this->ok([
            'version' => $this->version($version),
            'page' => new PageResource($page->refresh()),
        ]);
    }

    /**
     * Publish sanitized content to the live site.
     */
    public function publish(CustomizationPublishRequest $request, Page $page): JsonResponse
    {
        $published = $this->editor->publish(
            $page,
            $request->content(),
            $this->apiUser($request),
            $request->pageMetadata(),
        );

        return $this->ok([
            'html' => $published['html'],
            'version' => $this->version($published['version']),
            'page' => new PageResource($page->refresh()),
        ]);
    }

    /**
     * Take the page off the live site while keeping its content and history.
     */
    public function unpublish(CustomizationUnpublishRequest $request, Page $page): JsonResponse
    {
        if (! $this->editor->canUnpublish($page)) {
            return $this->fail(PageEditorService::SPECIAL_PAGE_CANNOT_BE_UNPUBLISHED, 'special_page');
        }

        $this->editor->unpublish($page, $this->apiUser($request));

        return $this->ok([
            'page' => new PageResource($page->refresh()),
        ]);
    }

    /**
     * Restore one of the page's earlier versions as a new draft, or publish it straight away.
     */
    public function restore(CustomizationRestoreRequest $request, Page $page): JsonResponse
    {
        $restored = $this->editor->restore(
            $page,
            $request->versionId(),
            $request->shouldPublish(),
            $this->apiUser($request),
        );

        return $this->ok([
            'published' => $restored['html'] !== null,
            'html' => $restored['html'],
            'content' => $restored['content'],
            'version' => $this->version($restored['version']),
            'page' => new PageResource($page->refresh()),
        ]);
    }

    private function version(?PageVersion $version): ?PageVersionResource
    {
        return $version === null ? null : new PageVersionResource($version->loadMissing('user'));
    }
}
