<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filters the audit log the way the admin audit-log page does. Shared with the public API.
 */
class AuditLogSearch
{
    /**
     * Filters matched exactly against the column of the same name.
     *
     * @var list<string>
     */
    public const EXACT_FILTERS = [
        'category',
        'action',
        'outcome',
        'severity',
        'actor_type',
        'actor_id',
        'subject_type',
        'subject_id',
        'request_id',
        'ip',
    ];

    /**
     * Read every supported filter from the request. Missing filters become empty strings.
     *
     * @return array<string, string>
     */
    public function filtersFrom(Request $request): array
    {
        return collect([...self::EXACT_FILTERS, 'q'])
            ->mapWithKeys(fn (string $filter): array => [$filter => $request->string($filter)->toString()])
            ->all();
    }

    /**
     * Audit log entries matching the filters, newest first.
     *
     * @param  array<string, string>  $filters
     * @return Builder<AuditLog>
     */
    public function query(array $filters): Builder
    {
        $query = AuditLog::query()->orderByDesc('occurred_at');

        foreach (self::EXACT_FILTERS as $filter) {
            if (($filters[$filter] ?? '') !== '') {
                $query->where($filter, $filters[$filter]);
            }
        }

        $search = $filters['q'] ?? '';

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('message', 'like', '%'.$search.'%')
                    ->orWhere('actor_name', 'like', '%'.$search.'%')
                    ->orWhere('action', 'like', '%'.$search.'%');
            });
        }

        return $query;
    }
}
