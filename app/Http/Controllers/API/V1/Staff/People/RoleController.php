<?php

namespace App\Http\Controllers\API\V1\Staff\People;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\API\V1\Staff\People\RoleResource;
use App\Services\Admin\RoleDirectoryService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Read-only roles. There are deliberately no endpoints here that change a role.
 */
class RoleController extends ApiController
{
    public function __construct(private readonly RoleDirectoryService $roleDirectory) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return RoleResource::collection(
            $this->roleDirectory->rolesQuery()->paginate($this->perPage($request))->withQueryString(),
        );
    }

    /**
     * One role. The users holding it are included only for callers who may also view users.
     */
    public function show(Request $request, int $role): RoleResource
    {
        $model = $this->roleDirectory->rolesQuery()->findOrFail($role);

        if ($this->apiUser($request)->can('view-users')) {
            $this->roleDirectory->loadAssignedUsers($model);
        }

        return new RoleResource($model);
    }
}
