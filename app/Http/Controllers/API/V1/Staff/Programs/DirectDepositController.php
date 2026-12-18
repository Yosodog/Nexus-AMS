<?php

namespace App\Http\Controllers\API\V1\Staff\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\DeleteDirectDepositBracketsRequest;
use App\Http\Requests\Admin\StoreDirectDepositBracketRequest;
use App\Http\Requests\Admin\UpdateDirectDepositBracketsRequest;
use App\Http\Resources\API\V1\Staff\Programs\DirectDepositBracketResource;
use App\Http\Resources\API\V1\Staff\Programs\DirectDepositEnrollmentResource;
use App\Models\DirectDepositEnrollment;
use App\Models\DirectDepositTaxBracket;
use App\Services\DirectDepositBracketService;
use Illuminate\Http\JsonResponse;

/**
 * Direct deposit enrollments and tax brackets. Bracket changes go through DirectDepositBracketService,
 * the same code the admin accounts page uses.
 */
class DirectDepositController extends ApiController
{
    public function __construct(private readonly DirectDepositBracketService $brackets) {}

    public function show(): JsonResponse
    {
        return $this->ok([
            'brackets' => $this->bracketList(),
            'enrollments' => DirectDepositEnrollmentResource::collection(
                DirectDepositEnrollment::with(['account.user', 'offshore'])->get()
            )->resolve(),
        ]);
    }

    public function storeBracket(StoreDirectDepositBracketRequest $request): JsonResponse
    {
        $bracket = $this->brackets->create($request->input('city_number'));

        return $this->created((new DirectDepositBracketResource($bracket->refresh()))->resolve());
    }

    public function updateBrackets(UpdateDirectDepositBracketsRequest $request): JsonResponse
    {
        $rates = $this->brackets->updateRates($request->validated());

        if ($rates === []) {
            return $this->fail('No rates provided to update.', 'no_rates');
        }

        return $this->ok(['brackets' => $this->bracketList()], ['updated_rates' => $rates]);
    }

    public function destroyBrackets(DeleteDirectDepositBracketsRequest $request): JsonResponse
    {
        $deleted = $this->brackets->delete($request->input('selected'));

        return $this->ok(['brackets' => $this->bracketList()], ['deleted' => $deleted]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function bracketList(): array
    {
        return DirectDepositBracketResource::collection(
            DirectDepositTaxBracket::orderBy('city_number')->get()
        )->resolve();
    }
}
