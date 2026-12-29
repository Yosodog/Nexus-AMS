<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\AuditLogSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private readonly AuditLogSearch $search) {}

    public function index(Request $request): View
    {
        $this->authorize('view-diagnostic-info');

        $filters = $this->search->filtersFrom($request);

        $logs = $this->search->query($filters)->paginate(50)->withQueryString();

        $categories = AuditLog::query()->distinct()->orderBy('category')->pluck('category');
        $outcomes = AuditLog::query()->distinct()->orderBy('outcome')->pluck('outcome');
        $severities = AuditLog::query()->distinct()->orderBy('severity')->pluck('severity');
        $actorTypes = AuditLog::query()->distinct()->orderBy('actor_type')->pluck('actor_type');

        return view('admin.audit-logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'categories' => $categories,
            'outcomes' => $outcomes,
            'severities' => $severities,
            'actorTypes' => $actorTypes,
        ]);
    }
}
