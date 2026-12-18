<?php

namespace App\Http\Controllers\API\V1\Staff\Oversight;

use App\Enums\AuditTargetType;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\AuditRulePreviewRequest;
use App\Http\Requests\Admin\AuditRuleRequest;
use App\Http\Requests\API\V1\Staff\Oversight\ListAuditRulesRequest;
use App\Http\Requests\API\V1\Staff\Oversight\ListAuditViolationsRequest;
use App\Http\Resources\API\V1\Staff\Oversight\AuditFindingResource;
use App\Http\Resources\API\V1\Staff\Oversight\AuditRuleResource;
use App\Models\AuditRule;
use App\Services\Audit\AuditOverviewService;
use App\Services\Audit\AuditPreviewService;
use App\Services\Audit\AuditRuleLifecycleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use RuntimeException;

class AuditRuleController extends ApiController
{
    public function __construct(
        private readonly AuditOverviewService $overview,
        private readonly AuditPreviewService $previewService,
        private readonly AuditRuleLifecycleService $lifecycle,
    ) {}

    /**
     * Audit rules with their current violation count, highest priority first.
     */
    public function index(ListAuditRulesRequest $request): AnonymousResourceCollection
    {
        $rules = $this->overview->rulesQuery($request->filters())->paginate($this->perPage($request));
        $this->overview->withSummaries($rules->getCollection());

        return AuditRuleResource::collection($rules);
    }

    public function show(AuditRule $auditRule): AuditRuleResource
    {
        return new AuditRuleResource($this->withViolationCount($auditRule));
    }

    /**
     * The nations or cities that currently match the rule.
     */
    public function violations(ListAuditViolationsRequest $request, AuditRule $auditRule): AnonymousResourceCollection
    {
        return AuditFindingResource::collection(
            $this->overview->violationsQuery($auditRule, $request->filters())->paginate($this->perPage($request)),
        );
    }

    public function store(AuditRuleRequest $request): JsonResponse
    {
        $rule = $this->lifecycle->createFromInput($request->validated(), $this->apiUser($request));

        return (new AuditRuleResource($this->withViolationCount($rule)))
            ->response()
            ->setStatusCode(JsonResponse::HTTP_CREATED);
    }

    public function update(AuditRuleRequest $request, AuditRule $auditRule): AuditRuleResource
    {
        $rule = $this->lifecycle->updateFromInput($auditRule, $request->validated(), $this->apiUser($request));

        return new AuditRuleResource($this->withViolationCount($rule));
    }

    /**
     * Disable the rule and close its current findings. The rule itself is kept.
     */
    public function destroy(Request $request, AuditRule $auditRule): AuditRuleResource
    {
        $rule = $this->lifecycle->disable($auditRule, $this->apiUser($request));

        return new AuditRuleResource($this->withViolationCount($rule));
    }

    /**
     * Test a rule definition against current data without saving it.
     */
    public function preview(AuditRulePreviewRequest $request): JsonResponse
    {
        try {
            $preview = $this->previewService->preview(
                $this->apiUser($request),
                AuditTargetType::from((string) $request->validated('target_type')),
                $request->validated('definition'),
            );
        } catch (RuntimeException $exception) {
            return $this->fail($exception->getMessage(), 'audit_preview_failed', extra: [
                'errors' => ['definition' => [$exception->getMessage()]],
            ]);
        }

        return $this->ok([
            'definition' => $preview['definition'],
            'plain_language_summary' => $preview['plain_language_summary'],
            'match_count' => (int) $preview['match_count'],
            'sample_limit' => (int) $preview['sample_limit'],
            'samples' => array_map(static fn (array $sample): array => [
                'id' => $sample['id'],
                'label' => $sample['label'],
                'secondary_label' => $sample['secondary_label'],
                'target_key' => $sample['target_key'],
                'evidence' => $sample['evidence'],
                'warnings' => $sample['warnings'],
            ], $preview['samples']),
            'warnings' => $preview['warnings'],
            'evaluation_time_ms' => (int) $preview['evaluation_time_ms'],
            'definition_fingerprint' => $preview['definition_fingerprint'],
            'confirmation_token' => $preview['confirmation_token'],
        ]);
    }

    private function withViolationCount(AuditRule $rule): AuditRule
    {
        return $rule->loadCount(['results' => fn ($query) => $query->current()]);
    }
}
