<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\Admin\StoreRecruitmentMessageRequest;
use App\Http\Requests\API\V1\Staff\People\UpdateRecruitmentMessageRequest;
use App\Http\Resources\API\V1\Staff\People\RecruitmentMessageResource;
use App\Http\Resources\API\V1\Staff\People\RecruitmentOverviewResource;
use App\Models\RecruitmentMessage;
use App\Services\Admin\RecruitmentAdminService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recruitment message variants and their A/B test numbers. Recruitment settings, the cohort
 * reset and the test send stay on the website.
 */
class RecruitmentController extends ApiController
{
    public function __construct(private readonly RecruitmentAdminService $recruitmentAdmin) {}

    public function show(): RecruitmentOverviewResource
    {
        return new RecruitmentOverviewResource($this->recruitmentAdmin->overview());
    }

    public function storeMessage(StoreRecruitmentMessageRequest $request): JsonResponse
    {
        $message = $this->recruitmentAdmin->createMessage([
            'name' => $request->string('name')->toString(),
            'subject' => $request->string('subject')->toString(),
            'message' => $request->input('message'),
            'is_active' => $request->boolean('is_active'),
        ]);

        return (new RecruitmentMessageResource($message->refresh()))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function updateMessage(UpdateRecruitmentMessageRequest $request, RecruitmentMessage $message): RecruitmentMessageResource
    {
        $this->ensureVariant($message);

        $this->recruitmentAdmin->updateMessage($message, [
            'name' => $request->string('name')->toString(),
            'subject' => $request->string('subject')->toString(),
            'message' => $request->input('message'),
            'is_active' => $request->activeState((bool) $message->is_active),
        ]);

        return new RecruitmentMessageResource($message->refresh());
    }

    public function destroyMessage(RecruitmentMessage $message): JsonResponse
    {
        $this->ensureVariant($message);

        $this->recruitmentAdmin->deleteMessage($message);

        return $this->ok(['id' => $message->id, 'deleted' => true]);
    }

    public function toggleMessage(RecruitmentMessage $message): RecruitmentMessageResource
    {
        $this->ensureVariant($message);

        $this->recruitmentAdmin->toggleMessage($message);

        return new RecruitmentMessageResource($message->refresh());
    }

    /**
     * The follow-up template is stored in the same table but is a recruitment setting, and
     * settings are not editable with a token. Only the variants the overview lists can be changed.
     */
    private function ensureVariant(RecruitmentMessage $message): void
    {
        abort_if($message->type === 'follow_up', Response::HTTP_NOT_FOUND);
    }
}
