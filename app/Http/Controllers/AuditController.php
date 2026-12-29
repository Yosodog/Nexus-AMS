<?php

namespace App\Http\Controllers;

use App\Exceptions\ProfitabilityContextUnavailable;
use App\Exceptions\ProfitabilityPricingUnavailable;
use App\Http\Requests\AuditAcknowledgeRequest;
use App\Http\Requests\AuditSnoozeRequest;
use App\Http\Requests\RegenerateNationBuildRecommendationRequest;
use App\Models\AuditResult;
use App\Services\AllianceMemberEligibilityService;
use App\Services\Audit\AuditRemediationService;
use App\Services\Audit\MemberAuditCenterService;
use App\Services\NationBuildRecommendationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function __construct(
        private readonly MemberAuditCenterService $auditCenter,
        private readonly NationBuildRecommendationService $recommendationService,
        private readonly AllianceMemberEligibilityService $eligibilityService,
        private readonly AuditRemediationService $remediationService,
    ) {}

    public function index(): View|RedirectResponse
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('user.dashboard')->with([
                'alert-message' => 'Link a nation to view audit results.',
                'alert-type' => 'error',
            ]);
        }

        $nation = $this->eligibilityService->nationFor($user);

        $nation->load(['cities', 'buildRecommendation']);

        ['recommendation' => $recommendation, 'pending' => $buildRecommendationPending]
            = $this->auditCenter->buildRecommendation($nation);

        return view('audit.index', [
            'nation' => $nation,
            'violationsByPriority' => $this->auditCenter->findingsByPriority($nation),
            'priorityOrder' => $this->auditCenter->priorityOrder(),
            'buildRecommendation' => $recommendation,
            'buildRecommendationPending' => $buildRecommendationPending,
            'buildRecommendationJson' => $recommendation
                ? json_encode($recommendation->recommended_build_json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
                : null,
            'buildRecommendationGroups' => $recommendation
                ? $this->recommendationService->buildDisplayGroups($recommendation->recommended_build_json ?? [])
                : [],
            'remediationHistory' => $this->auditCenter->remediationHistory($nation),
        ]);
    }

    public function acknowledge(AuditAcknowledgeRequest $request, AuditResult $auditResult): RedirectResponse
    {
        $this->remediationService->acknowledge(
            $request->user(),
            $auditResult,
            $request->validated('note'),
        );

        return redirect()->route('audit.index')->with([
            'alert-message' => 'Audit finding acknowledged.',
            'alert-type' => 'success',
        ]);
    }

    public function snooze(AuditSnoozeRequest $request, AuditResult $auditResult): RedirectResponse
    {
        $this->remediationService->snooze(
            $request->user(),
            $auditResult,
            (int) $request->validated('hours'),
        );

        return redirect()->route('audit.index')->with([
            'alert-message' => 'Discord audit reminders snoozed.',
            'alert-type' => 'success',
        ]);
    }

    public function regenerate(RegenerateNationBuildRecommendationRequest $request): RedirectResponse
    {
        $nation = $this->eligibilityService->nationFor($request->user());

        try {
            $this->auditCenter->queueBuildRecommendationRefresh($nation);
        } catch (ProfitabilityPricingUnavailable|ProfitabilityContextUnavailable) {
            return redirect()->route('audit.index')->with([
                'alert-message' => 'Build calculation inputs are temporarily unavailable. The current recommendation remains active.',
                'alert-type' => 'error',
            ]);
        }

        return redirect()->route('audit.index')->with([
            'alert-message' => 'Build recommendation queued for regeneration.',
            'alert-type' => 'success',
        ]);
    }
}
