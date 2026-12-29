<?php

namespace App\Http\Controllers\API\V1\Staff\Finance;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\API\V1\Staff\Finance\MemberTransferResource;
use App\Models\MemberTransfer;
use App\Services\MemberTransferService;
use Illuminate\Http\Request;

class MemberTransferController extends ApiController
{
    public function __construct(private readonly MemberTransferService $memberTransferService) {}

    public function show(MemberTransfer $memberTransfer): MemberTransferResource
    {
        return new MemberTransferResource($this->withParties($memberTransfer));
    }

    /**
     * Cancel a pending transfer on a member's behalf and return the funds to the sender.
     */
    public function cancel(Request $request, MemberTransfer $memberTransfer): MemberTransferResource
    {
        $canceled = $this->memberTransferService->cancelTransfer($this->apiUser($request), $memberTransfer, true);

        return new MemberTransferResource($this->withParties($canceled));
    }

    private function withParties(MemberTransfer $memberTransfer): MemberTransfer
    {
        return $memberTransfer->load([
            'fromAccount:id,name,nation_id',
            'toAccount:id,name,nation_id',
            'fromNation:id,leader_name,nation_name',
            'toNation:id,leader_name,nation_name',
            'createdBy:id,name',
        ]);
    }
}
