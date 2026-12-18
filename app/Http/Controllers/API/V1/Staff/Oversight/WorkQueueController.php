<?php

namespace App\Http\Controllers\API\V1\Staff\Oversight;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Oversight\WorkQueueRequest;
use App\Http\Resources\API\V1\Staff\Oversight\WorkQueueItemResource;
use App\Services\StaffWorkQueue\StaffWorkQueueQuery;
use App\Services\StaffWorkQueue\StaffWorkQueueRegistry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorkQueueController extends ApiController
{
    public function __construct(
        private readonly StaffWorkQueueRegistry $registry,
        private readonly StaffWorkQueueQuery $query,
    ) {}

    /**
     * Pending work the caller is allowed to review, with the same filters as the admin work queue.
     */
    public function index(WorkQueueRequest $request): AnonymousResourceCollection
    {
        $types = $request->allowedTypes();
        $projection = $this->registry->forUser($this->apiUser($request), $request->boolean('refresh'));
        $items = array_values(array_filter(
            $projection['items'],
            static fn (array $item): bool => isset($types[$item['type']]),
        ));
        $counts = array_intersect_key($projection['counts'], $types);
        $failures = array_intersect_key($projection['failures'], $types);
        $filters = $request->filters();
        $perPage = $this->perPage($request);

        $page = $this->query->paginate(
            items: $items,
            filters: $filters,
            page: (int) ($request->validated('page') ?? 1),
            perPage: $perPage,
            queryParameters: [...$filters->toArray(), 'per_page' => $perPage],
        )->withPath($request->url());

        return WorkQueueItemResource::collection($page)->additional(['meta' => [
            'unfiltered_total' => array_sum($counts),
            'generated_at' => $projection['generated_at'],
            'types' => collect($types)->map(fn (string $label, string $type): array => [
                'type' => $type,
                'label' => $label,
                'count' => isset($failures[$type]) ? null : (int) ($counts[$type] ?? 0),
                'available' => ! isset($failures[$type]),
            ])->values(),
            'owners' => collect($this->query->ownerOptions($items))->map(fn (string $label, string $key): array => [
                'key' => (string) $key,
                'label' => $label,
            ])->values(),
        ]]);
    }
}
