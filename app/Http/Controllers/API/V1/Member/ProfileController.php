<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\Api\V1\Member\ProfileResource;
use Illuminate\Http\Request;

class ProfileController extends ApiController
{
    /**
     * The signed-in user, their nation, roles and staff permissions.
     */
    public function show(Request $request): ProfileResource
    {
        return new ProfileResource($this->apiUser($request)->loadMissing(['nation', 'roles.permissions']));
    }
}
