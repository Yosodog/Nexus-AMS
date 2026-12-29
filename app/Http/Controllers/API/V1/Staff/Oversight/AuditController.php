<?php

namespace App\Http\Controllers\API\V1\Staff\Oversight;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\UpdateAuditRemediationRequest;
use App\Http\Resources\API\V1\Staff\Oversight\AuditFindingResource;
use App\Http\Resources\API\V1\Staff\Oversight\AuditRuleResource;
use App\Jobs\RunAuditsJob;
use App\Models\AuditResult;
use App\Services\Audit\AuditOverviewService;
use App\Services\Audit\AuditRemediationService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class AuditController extends ApiController
{
    public function __construct(
        private readonly AuditOverviewService $overview,
        private readonly AuditRemediationService $remediation,
    ) {}

    /**
     * The audit overview: headline counts, every rule and the findings that need attention first.
     */
    public function index(): JsonResponse
    {
        $overview = $this->overview->overview();
        $summary = $overview['summary'];

        return $this->ok([
            'summary' => [
                'total_rules' => (int) $summary['total_rules'],
                'enabled_rules' => (int) $summary['enabled_rules'],
                'unhealthy_rules' => (int) $summary['unhealthy_rules'],
                'violations_total' => (int) $summary['violations_total'],
                'violations_by_priority' => (object) array_map(intval(...), $summary['violations_by_priority']),
                'violations_by_target' => (object) array_map(intval(...), $summary['violations_by_target']),
                'overdue_findings' => (int) $summary['overdue_findings'],
            ],
            'rules' => AuditRuleResource::collection($overview['rules']),
            'attention_findings' => AuditFindingResource::collection($overview['attention_findings']),
        ]);
    }

    /**
     * Queue a full audit run.
     */
    public function run(): JsonResponse
    {
        RunAuditsJob::dispatch();

        return $this->ok([
            'queued' => true,
            'message' => AuditOverviewService::RUN_QUEUED_NOTICE,
        ], status: Response::HTTP_ACCEPTED);
    }

    /**
     * Audit reminders go out with the daily digest, so there is nothing to send on demand.
     */
    public function notify(): JsonResponse
    {
        return $this->ok([
            'sent' => false,
            'message' => AuditOverviewService::REMINDER_NOTICE,
        ]);
    }

    /**
     * Set a finding's due date, waiver and staff note.
     */
    public function updateRemediation(UpdateAuditRemediationRequest $request, AuditResult $auditResult): AuditFindingResource
    {
        return new AuditFindingResource($this->remediation->updateByAdminFromInput(
            $this->apiUser($request),
            $auditResult,
            $request->validated(),
        ));
    }
}
