<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Requests\UpdateMMRAssistantPreferencesRequest;
use App\Http\Resources\API\V1\Programs\MmrAssistantResource;
use App\Services\MemberProgramService;
use Illuminate\Http\Request;

class MmrAssistantController extends ProgramApiController
{
    public function __construct(private readonly MemberProgramService $memberPrograms) {}

    /**
     * The caller's MMR Assistant preferences, current prices and recent purchases.
     */
    public function show(Request $request): MmrAssistantResource
    {
        return new MmrAssistantResource($this->memberPrograms->mmrAssistantStatus($this->nation($request)));
    }

    /**
     * Save the caller's MMR Assistant preferences.
     */
    public function update(UpdateMMRAssistantPreferencesRequest $request): MmrAssistantResource
    {
        $nation = $this->nation($request);

        $this->memberPrograms->updateMmrAssistantPreferences($nation, $request->validated());

        return new MmrAssistantResource($this->memberPrograms->mmrAssistantStatus($nation));
    }
}
