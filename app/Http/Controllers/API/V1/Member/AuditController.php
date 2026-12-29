<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Enums\AuditPriority;
use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\AuditAcknowledgeRequest;
use App\Http\Requests\AuditSnoozeRequest;
use App\Http\Resources\API\V1\Member\AuditFindingResource;
use App\Http\Resources\API\V1\Member\AuditHistoryEventResource;
use App\Models\AuditResult;
use App\Models\User;
use App\Services\AllianceMemberEligibilityService;
use App\Services\Audit\AuditRemediationService;
use App\Services\Audit\MemberAuditCenterService;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuditController extends ApiController
{
    public function __construct(
        private readonly AllianceMemberEligibilityService $eligibility,
        private readonly MemberAuditCenterService $auditCenter,
        private readonly AuditRemediationService $remediation,
    ) {}

    /**
     * The caller's current audit findings, most urgent first, with their recent remediation history.
     */
    public function index(Request $request): JsonResponse
    {
        $nation = $this->eligibility->nationFor($this->apiUser($request));
        $byPriority = $this->auditCenter->findingsByPriority($nation);
        $findings = collect($this->auditCenter->priorityOrder())
            ->flatMap(fn (AuditPriority $priority) => $byPriority->get($priority->value, collect())->all())
            ->values();

        return $this->ok([
            'summary' => [
                'total' => $findings->count(),
                'high_priority' => $byPriority->get(AuditPriority::High->value, collect())->count(),
                'overdue' => $findings
                    ->filter(fn (AuditResult $finding): bool => $finding->due_at !== null && $finding->due_at->isPast())
                    ->count(),
            ],
            'findings' => AuditFindingResource::collection($findings)->resolve($request),
            'history' => AuditHistoryEventResource::collection($this->auditCenter->remediationHistory($nation))->resolve($request),
        ]);
    }

    public function acknowledge(AuditAcknowledgeRequest $request, AuditResult $auditResult): AuditFindingResource
    {
        $user = $this->apiUser($request);

        return new AuditFindingResource($this->forOwnFinding(
            $user,
            fn (): AuditResult => $this->remediation->acknowledge($user, $auditResult, $request->validated('note')),
        ));
    }

    public function snooze(AuditSnoozeRequest $request, AuditResult $auditResult): AuditFindingResource
    {
        $user = $this->apiUser($request);

        return new AuditFindingResource($this->forOwnFinding(
            $user,
            fn (): AuditResult => $this->remediation->snooze($user, $auditResult, (int) $request->validated('hours')),
        ));
    }

    /**
     * Run a remediation action. A caller who is not an alliance member is refused (403);
     * a member acting on a finding that is not theirs is told it does not exist (404),
     * which is the only reason the service refuses an eligible member.
     *
     * @param  Closure(): AuditResult  $action
     */
    private function forOwnFinding(User $user, Closure $action): AuditResult
    {
        $this->eligibility->nationFor($user);

        try {
            return $action();
        } catch (AuthorizationException) {
            abort(Response::HTTP_NOT_FOUND, 'Audit finding not found.');
        }
    }
}
