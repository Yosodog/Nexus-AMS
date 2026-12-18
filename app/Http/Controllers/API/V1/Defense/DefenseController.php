<?php

namespace App\Http\Controllers\API\V1\Defense;

use App\Http\Controllers\API\V1\ApiController;
use App\Models\Nation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shared helpers for the member defense endpoints.
 */
abstract class DefenseController extends ApiController
{
    /**
     * The caller's own nation. Accounts without a synced nation cannot use nation-scoped endpoints.
     */
    protected function nation(Request $request): Nation
    {
        $this->nationId($request);
        $nation = $this->apiUser($request)->nation;

        abort_if($nation === null, Response::HTTP_FORBIDDEN, 'Your account is not linked to a nation.');

        return $nation;
    }
}
