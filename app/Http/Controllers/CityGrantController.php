<?php

namespace App\Http\Controllers;

use App\Enums\GrantRepaymentProgram;
use App\Exceptions\CityGrantRequestException;
use App\Http\Requests\StoreCityGrantRequest;
use App\Services\GrantRepayments\GrantStayPolicy;
use App\Services\MemberCityGrantService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class CityGrantController
{
    public function index(): View
    {
        $nation = Auth::user()->nation;
        $accounts = $nation->accounts;

        return view('grants.city_grants', [
            ...app(MemberCityGrantService::class)->overview($nation),
            'accounts' => $accounts,
            'repaymentDays' => app(GrantStayPolicy::class)->noticeDays(GrantRepaymentProgram::CityGrant),
        ]);
    }

    public function request(StoreCityGrantRequest $request): RedirectResponse
    {
        $memberCityGrantService = app(MemberCityGrantService::class);

        try {
            $accountId = (int) $request->validated('account_id');
            $nation = Auth::user()->nation;

            $memberCityGrantService->submitRequest($nation, $accountId);
        } catch (CityGrantRequestException $exception) {
            return $this->failureResponse($request, $memberCityGrantService->failureMessage($exception->reason));
        } catch (Throwable $exception) {
            $referenceId = (string) Str::uuid();

            Log::error('City grant request failed unexpectedly.', [
                'reference_id' => $referenceId,
                'nation_id' => Auth::user()?->nation_id,
                'account_id' => $request->input('account_id'),
                'exception_class' => $exception::class,
                'exception' => $exception,
            ]);

            return $this->failureResponse(
                $request,
                "We couldn't submit your city grant because of an unexpected error. Try again, or contact the economics team with reference {$referenceId}."
            );
        }

        return redirect()
            ->route('grants.city')
            ->with([
                'alert-message' => 'City grant requested! Please give us up to 24 hours to review your request.',
                'alert-type' => 'success',
            ]);
    }

    private function failureResponse(StoreCityGrantRequest $request, string $message): RedirectResponse
    {
        return redirect()
            ->route('grants.city')
            ->withInput($request->safe()->only('account_id'))
            ->withErrors(['city_grant' => $message])
            ->with([
                'alert-message' => $message,
                'alert-type' => 'error',
            ]);
    }
}
