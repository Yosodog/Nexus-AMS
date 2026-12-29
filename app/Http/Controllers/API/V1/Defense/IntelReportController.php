<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Requests\API\V1\Defense\IntelReportIndexRequest;
use App\Http\Requests\StoreIntelReportRequest;
use App\Http\Resources\API\V1\Defense\IntelReportResource;
use App\Http\Resources\API\V1\Defense\NationSummary;
use App\Models\Nation;
use App\Services\IntelReportParser;
use App\Services\IntelReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class IntelReportController extends DefenseController
{
    /**
     * The alliance's shared spy reports, newest first.
     */
    public function index(IntelReportIndexRequest $request, IntelReportService $service): AnonymousResourceCollection|JsonResponse
    {
        $nationId = $request->integer('nation_id');
        $selectedNation = null;

        if ($nationId) {
            $selectedNation = Nation::query()->find($nationId);

            if ($selectedNation === null) {
                return $this->fail('Nation not found.', 'nation_not_found', Response::HTTP_NOT_FOUND);
            }
        }

        $reports = $service->reportsQuery($selectedNation)
            ->paginate($this->perPage($request))
            ->appends($request->only('nation_id'));

        return IntelReportResource::collection($reports)->additional([
            'meta' => [
                'nation' => NationSummary::from($selectedNation),
            ],
        ]);
    }

    /**
     * Parse a pasted spy report and share it with the alliance.
     */
    public function store(
        StoreIntelReportRequest $request,
        IntelReportParser $parser,
        IntelReportService $service,
    ): JsonResponse {
        try {
            $parsed = $parser->parse($request->input('report'));
        } catch (InvalidArgumentException $exception) {
            return $this->fail($exception->getMessage(), 'intel_report_unreadable');
        }

        $source = $request->filled('source')
            ? $request->string('source')->toString()
            : 'api';

        $report = $service->store($parsed, $source, $this->apiUser($request)->id);

        return (new IntelReportResource($report->load(['nation', 'user'])))
            ->response()
            ->setStatusCode($report->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK);
    }
}
