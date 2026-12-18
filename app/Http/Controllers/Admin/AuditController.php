<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAuditRemediationRequest;
use App\Jobs\RunAuditsJob;
use App\Models\AuditResult;
use App\Models\AuditRule;
use App\Services\Audit\AuditOverviewService;
use App\Services\Audit\AuditRemediationService;
use App\Services\Audit\AuditRuleDefinitionService;
use App\Services\Audit\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly AuditRemediationService $remediationService,
        private readonly AuditRuleDefinitionService $definitions,
        private readonly AuditOverviewService $overview,
    ) {}

    public function index(): View
    {
        $this->authorize('view-audits');

        $overview = $this->overview->overview();

        return view('admin.audits.index', [
            'rules' => $overview['rules'],
            'summary' => $overview['summary'],
            'attentionFindings' => $overview['attention_findings'],
        ]);
    }

    public function violations(Request $request, AuditRule $auditRule): View
    {
        $this->authorize('view-audits');

        return view('admin.audits.rule-violations', [
            'rule' => $auditRule,
            'violations' => $this->overview->violationsQuery($auditRule, $request->query())->get(),
            'plainLanguageSummary' => $this->overview->summarize($auditRule, 'This rule needs to be rebuilt.'),
        ]);
    }

    public function run(): RedirectResponse
    {
        $this->authorize('manage-audits');

        RunAuditsJob::dispatch();

        return redirect()->route('admin.audits.index')->with([
            'alert-message' => AuditOverviewService::RUN_QUEUED_NOTICE,
            'alert-type' => 'success',
        ]);
    }

    public function updateRemediation(UpdateAuditRemediationRequest $request, AuditResult $auditResult): RedirectResponse
    {
        $this->remediationService->updateByAdminFromInput($request->user(), $auditResult, $request->validated());

        return back()->with([
            'alert-message' => 'Audit remediation updated.',
            'alert-type' => 'success',
        ]);
    }

    public function notify(): RedirectResponse
    {
        $this->authorize('manage-audits');

        return redirect()->route('admin.audits.index')->with([
            'alert-message' => AuditOverviewService::REMINDER_NOTICE,
            'alert-type' => 'info',
        ]);
    }
}
