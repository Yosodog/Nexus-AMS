<?php

namespace App\Http\Controllers\API\V1\Member;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Resources\API\V1\Member\DashboardResource;
use App\Http\Resources\API\V1\Member\ProfileResource;
use App\Models\Nation;
use App\Services\MemberDashboardService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends ApiController
{
    /**
     * The signed-in user, their nation, roles and staff permissions.
     */
    public function show(Request $request): ProfileResource
    {
        return new ProfileResource($this->apiUser($request)->loadMissing(['nation', 'roles.permissions']));
    }

    /**
     * The summary the member dashboard shows for the caller's own nation.
     */
    public function dashboard(Request $request, MemberDashboardService $dashboard): DashboardResource
    {
        $this->nationId($request);
        $nation = $this->apiUser($request)->nation;

        abort_unless($nation instanceof Nation, Response::HTTP_NOT_FOUND, 'Your linked nation has not been synced yet.');

        return new DashboardResource($dashboard->forNation($nation->loadMissing('alliance')));
    }
}
