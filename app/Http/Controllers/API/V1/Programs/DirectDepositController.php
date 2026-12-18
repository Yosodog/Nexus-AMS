<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\EnrollDirectDepositRequest;
use App\Http\Resources\API\V1\Programs\DirectDepositResource;
use App\Models\Account;
use App\Services\DirectDepositService;
use App\Services\MemberProgramService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class DirectDepositController extends ProgramApiController
{
    public function __construct(
        private readonly DirectDepositService $directDeposit,
        private readonly MemberProgramService $memberPrograms,
    ) {}

    /**
     * Whether the caller's nation is enrolled in Direct Deposit, and whether it can enroll.
     */
    public function show(Request $request): DirectDepositResource
    {
        return new DirectDepositResource($this->memberPrograms->directDepositStatus($this->nation($request)));
    }

    /**
     * Enroll in Direct Deposit, or change the account deposits go to.
     */
    public function store(EnrollDirectDepositRequest $request): JsonResponse
    {
        $nation = $this->nation($request);
        $account = Account::query()->findOrFail($request->integer('account_id'));

        $this->directDeposit->enroll($nation, $account);

        return (new DirectDepositResource($this->memberPrograms->directDepositStatus($nation)))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Ask to leave Direct Deposit. The enrollment stays until the nation's previous tax bracket is restored.
     */
    public function destroy(Request $request): DirectDepositResource
    {
        $nation = $this->nation($request);
        $queued = $this->memberPrograms->disenrollFromDirectDeposit($nation);

        return (new DirectDepositResource($this->memberPrograms->directDepositStatus($nation)))->additional([
            'meta' => [
                'disenrollment_queued' => $queued,
                'message' => $queued
                    ? 'Your Direct Deposit disenrollment was queued. Deposits remain protected until your previous tax bracket is restored.'
                    : 'You are not enrolled in Direct Deposit.',
            ],
        ]);
    }
}
