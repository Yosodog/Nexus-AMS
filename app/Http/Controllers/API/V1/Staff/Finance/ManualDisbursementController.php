<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Finance\SendManualCityGrantRequest;
use App\Http\Requests\API\V1\Staff\Finance\SendManualGrantRequest;
use App\Http\Requests\API\V1\Staff\Finance\SendManualLoanRequest;
use App\Http\Requests\API\V1\Staff\Finance\SendManualWarAidRequest;
use App\Models\CityGrantRequest;
use App\Models\GrantApplication;
use App\Models\Loan;
use App\Models\WarAidRequest;
use App\Services\Finance\ManualDisbursementService;
use App\Services\PWHelperService;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends aid straight to a member account, skipping the request queue. Every action runs the
 * same service as the admin pages.
 */
class ManualDisbursementController extends ApiController
{
    public function __construct(private readonly ManualDisbursementService $disbursements) {}

    public function grant(SendManualGrantRequest $request): JsonResponse
    {
        /** @var GrantApplication $application */
        [$application, $created, $grant] = $this->disbursements->sendGrant($request->user(), $request->validated());

        return $this->disbursed('grant', $created, $application, [
            'grant_id' => $application->grant_id,
            'grant_name' => $grant->name,
            'resources' => $this->resources($application),
        ]);
    }

    public function cityGrant(SendManualCityGrantRequest $request): JsonResponse
    {
        /** @var CityGrantRequest $grantRequest */
        [$grantRequest, $created] = $this->disbursements->sendCityGrant($request->user(), $request->validated());

        return $this->disbursed('city_grant', $created, $grantRequest, [
            'city_number' => (int) $grantRequest->city_number,
            'grant_amount' => (float) $grantRequest->grant_amount,
        ]);
    }

    public function loan(SendManualLoanRequest $request): JsonResponse
    {
        /** @var Loan $loan */
        [$loan, $created] = $this->disbursements->sendLoan($request->user(), $request->validated());

        return $this->disbursed('loan', $created, $loan, [
            'amount' => (float) $loan->amount,
            'remaining_balance' => (float) $loan->remaining_balance,
            'interest_rate' => (float) $loan->interest_rate,
            'term_weeks' => (int) $loan->term_weeks,
            'next_due_date' => $loan->next_due_date?->toIso8601String(),
        ]);
    }

    public function warAid(SendManualWarAidRequest $request): JsonResponse
    {
        /** @var WarAidRequest $aidRequest */
        [$aidRequest, $created] = $this->disbursements->sendWarAid($request->user(), $request->validated());

        return $this->disbursed('war_aid', $created, $aidRequest, [
            'note' => $aidRequest->note,
            'resources' => $this->resources($aidRequest),
        ]);
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function disbursed(string $type, bool $created, Model $workflow, array $details): JsonResponse
    {
        $status = $workflow->getAttribute('status');
        $approvedAt = $workflow->getAttribute('approved_at');

        return $this->ok([
            'type' => $type,
            'created' => $created,
            'record' => [
                'id' => $workflow->getKey(),
                'nation_id' => $workflow->getAttribute('nation_id'),
                'account_id' => $workflow->getAttribute('account_id'),
                'status' => $status instanceof BackedEnum ? $status->value : $status,
                'approved_at' => $approvedAt === null ? null : Carbon::parse($approvedAt)->toIso8601String(),
                ...$details,
            ],
        ], status: $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    /**
     * @return array<string, float>
     */
    private function resources(Model $workflow): array
    {
        return collect(PWHelperService::resources())
            ->mapWithKeys(fn (string $resource): array => [$resource => (float) ($workflow->getAttribute($resource) ?? 0)])
            ->all();
    }
}
