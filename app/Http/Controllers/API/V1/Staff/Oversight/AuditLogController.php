<?php

namespace App\Http\Controllers\API\V1\Staff\Oversight;

use App\Http\Controllers\API\V1\ApiController;
use App\Http\Requests\API\V1\Staff\Oversight\ListAuditLogsRequest;
use App\Http\Resources\API\V1\Staff\Oversight\AuditLogResource;
use App\Services\AuditLogSearch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AuditLogController extends ApiController
{
    public function __construct(private readonly AuditLogSearch $search) {}

    /**
     * Security and workflow events, newest first.
     */
    public function index(ListAuditLogsRequest $request): AnonymousResourceCollection
    {
        return AuditLogResource::collection(
            $this->search->query($this->search->filtersFrom($request))->paginate($this->perPage($request)),
        );
    }
}
