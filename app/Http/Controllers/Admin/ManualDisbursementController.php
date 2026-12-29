<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\ManualDisbursementException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SendManualCityGrantRequest;
use App\Http\Requests\Admin\SendManualGrantRequest;
use App\Http\Requests\Admin\SendManualLoanRequest;
use App\Http\Requests\Admin\SendManualWarAidRequest;
use App\Services\Finance\ManualDisbursementService;
use Illuminate\Http\RedirectResponse;

class ManualDisbursementController extends Controller
{
    public function __construct(private readonly ManualDisbursementService $disbursements) {}

    public function sendGrant(SendManualGrantRequest $request): RedirectResponse
    {
        try {
            [, , $grant] = $this->disbursements->sendGrant($request->user(), $request->validated());
        } catch (ManualDisbursementException $exception) {
            return back()->with([
                'alert-message' => $exception->getMessage(),
                'alert-type' => 'error',
            ]);
        }

        return back()
            ->with('alert-message', "Grant '{$grant->name}' sent manually — validation checks bypassed.")
            ->with('alert-type', 'success');
    }

    public function sendCityGrant(SendManualCityGrantRequest $request): RedirectResponse
    {
        try {
            [$grantRequest] = $this->disbursements->sendCityGrant($request->user(), $request->validated());
        } catch (ManualDisbursementException $exception) {
            return back()->with([
                'alert-message' => $exception->getMessage(),
                'alert-type' => 'error',
            ]);
        }

        return back()
            ->with('alert-message', "City grant for City #{$grantRequest->city_number} sent manually — validation checks bypassed.")
            ->with('alert-type', 'success');
    }

    public function sendLoan(SendManualLoanRequest $request): RedirectResponse
    {
        $this->disbursements->sendLoan($request->user(), $request->validated());

        return back()
            ->with('alert-message', 'Loan created and approved manually — eligibility checks bypassed.')
            ->with('alert-type', 'success');
    }

    public function sendWarAid(SendManualWarAidRequest $request): RedirectResponse
    {
        $this->disbursements->sendWarAid($request->user(), $request->validated());

        return back()
            ->with('alert-message', 'War aid dispatched manually — request queue bypassed.')
            ->with('alert-type', 'success');
    }
}
