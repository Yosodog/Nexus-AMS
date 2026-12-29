<?php

namespace App\Http\Controllers;

use App\Exceptions\UserErrorException;
use App\Http\Requests\EnrollDirectDepositRequest;
use App\Http\Requests\UpdateMMRAssistantPreferencesRequest;
use App\Models\Account;
use App\Services\DirectDepositService;
use App\Services\MemberProgramService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class DirectDepositController extends Controller
{
    public function __construct(
        public readonly DirectDepositService $directDepositService,
        private readonly MemberProgramService $memberProgramService,
    ) {}

    public function enroll(EnrollDirectDepositRequest $request): RedirectResponse
    {
        $nation = Auth::user()->nation;

        $account = Account::query()->findOrFail($request->integer('account_id'));

        try {
            $this->directDepositService->enroll($nation, $account);
        } catch (UserErrorException $e) {
            return back()->with([
                'alert-message' => $e->getMessage(),
                'alert-type' => 'error',
            ]);
        }

        return back()->with([
            'alert-message' => 'You have been enrolled in Direct Deposit.',
            'alert-type' => 'success',
        ]);
    }

    public function disenroll(): RedirectResponse
    {
        $nation = Auth::user()->nation;

        $queued = $this->memberProgramService->disenrollFromDirectDeposit($nation);

        return back()->with([
            'alert-message' => $queued
                ? 'Your Direct Deposit disenrollment was queued. Deposits remain protected until your previous tax bracket is restored.'
                : 'You are not enrolled in Direct Deposit.',
            'alert-type' => $queued ? 'success' : 'info',
        ]);
    }

    public function updateMMRA(UpdateMMRAssistantPreferencesRequest $request): RedirectResponse
    {
        $this->memberProgramService->updateMmrAssistantPreferences(Auth::user()->nation, $request->validated());

        return back()->with([
            'alert-message' => 'MMR Assistant preferences saved.',
            'alert-type' => 'success',
        ]);
    }
}
