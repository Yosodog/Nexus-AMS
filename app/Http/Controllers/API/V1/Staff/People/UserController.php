<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\People\ListUsersRequest;
use App\Http\Resources\API\V1\Staff\People\UserResource;
use App\Models\User;
use App\Services\Admin\UserDirectoryService;
use App\Services\DiscordAccountService;
use App\Services\RoleDelegationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only user directory. There are deliberately no endpoints here that change a user.
 */
class UserController extends ApiController
{
    public function __construct(
        private readonly UserDirectoryService $userDirectory,
        private readonly RoleDelegationService $roleDelegationService,
    ) {}

    public function index(ListUsersRequest $request): AnonymousResourceCollection
    {
        $actor = $this->apiUser($request);

        $users = $this->userDirectory
            ->directoryQuery($actor, $this->userDirectory->filtersFrom($request))
            ->paginate($this->perPage($request))
            ->withQueryString();

        return UserResource::collection($users)->additional([
            'meta' => ['summary' => $this->userDirectory->stats()],
        ]);
    }

    /**
     * One user with the directory's columns. The linked Discord account is added only when the
     * caller could open the admin edit page for this user (`edit-users` and allowed to manage them).
     */
    public function show(Request $request, int $user): UserResource
    {
        $actor = $this->apiUser($request);
        $resource = new UserResource($this->userDirectory->baseQuery($actor)->findOrFail($user));

        if ($actor->can('edit-users')) {
            $target = User::query()->select(['id'])->findOrFail($user);

            if ($this->canManage($actor, $target)) {
                $resource->withDiscordAccount(DiscordAccountService::getActiveAccount($target));
            }
        }

        return $resource;
    }

    /**
     * The delegation rule the admin edit page applies before showing a user's details.
     */
    private function canManage(User $actor, User $target): bool
    {
        try {
            $this->roleDelegationService->ensureCanManageUser($actor, $target);
        } catch (AuthorizationException) {
            return false;
        }

        return true;
    }
}
