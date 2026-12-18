<?php

namespace App\Http\Controllers\API\V1\Programs;

use App\Http\Controllers\API\V1\ApiController;
use App\Models\Nation;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Base for the member program endpoints (loans, grants, direct deposit, growth circles,
 * MMR assistant, market, lottery). All of them act on the caller's own nation.
 */
abstract class ProgramApiController extends ApiController
{
    protected function nation(Request $request): Nation
    {
        $this->nationId($request);

        $nation = $this->apiUser($request)->nation;

        abort_if($nation === null, Response::HTTP_FORBIDDEN, 'Your account is not linked to a nation.');

        return $nation;
    }
}
