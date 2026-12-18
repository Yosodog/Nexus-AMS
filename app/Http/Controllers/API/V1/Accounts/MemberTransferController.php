<?php

namespace App\Http\Controllers\API\V1\Accounts;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Accounts\ListMemberTransfersRequest;
use App\Http\Requests\API\V1\Accounts\SearchTransferRecipientsRequest;
use App\Http\Resources\API\V1\Accounts\MemberTransferResource;
use App\Http\Resources\API\V1\Accounts\TransferRecipientResource;
use App\Models\MemberTransfer;
use App\Services\MemberTransferService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class MemberTransferController extends ApiController
{
    public function __construct(private readonly MemberTransferService $memberTransfers) {}

    /**
     * Transfers the caller sent or was sent, newest first.
     */
    public function index(ListMemberTransfersRequest $request): AnonymousResourceCollection
    {
        $transfers = $this->memberTransfers
            ->queryForNation(
                $this->nationId($request),
                $request->validated('direction'),
                $request->validated('status'),
            )
            ->paginate($this->perPage($request))
            ->withQueryString();

        return MemberTransferResource::collection($transfers);
    }

    /**
     * Alliance members who can receive a transfer, with their open accounts.
     */
    public function recipients(SearchTransferRecipientsRequest $request): AnonymousResourceCollection
    {
        return TransferRecipientResource::collection(
            $this->memberTransfers->searchRecipients(
                trim((string) $request->validated('query')),
                (int) ($request->validated('limit') ?? 10),
            )
        );
    }

    /**
     * Accept a transfer sent to the caller: the held resources land in the destination account.
     */
    public function accept(Request $request, MemberTransfer $memberTransfer): MemberTransferResource
    {
        $this->ensureParty($request, $memberTransfer);

        return $this->present(
            $this->memberTransfers->acceptTransfer($this->apiUser($request), $memberTransfer)
        );
    }

    /**
     * Decline a transfer sent to the caller: the held resources go back to the sender.
     */
    public function decline(Request $request, MemberTransfer $memberTransfer): MemberTransferResource
    {
        $this->ensureParty($request, $memberTransfer);

        return $this->present(
            $this->memberTransfers->declineTransfer($this->apiUser($request), $memberTransfer)
        );
    }

    /**
     * Cancel a transfer the caller sent: the held resources go back to their account.
     */
    public function cancel(Request $request, MemberTransfer $memberTransfer): MemberTransferResource
    {
        $this->ensureParty($request, $memberTransfer);

        return $this->present(
            $this->memberTransfers->cancelTransfer($this->apiUser($request), $memberTransfer)
        );
    }

    /**
     * Transfers between other members answer 404. Whether the caller is the right
     * party for the action is then decided by the same service the website uses.
     */
    private function ensureParty(Request $request, MemberTransfer $memberTransfer): void
    {
        abort_unless(
            $this->memberTransfers->involvesNation($memberTransfer, $this->nationId($request)),
            Response::HTTP_NOT_FOUND,
        );
    }

    private function present(MemberTransfer $memberTransfer): MemberTransferResource
    {
        return new MemberTransferResource(
            $memberTransfer->load(['fromAccount', 'toAccount', 'fromNation', 'toNation'])
        );
    }
}
