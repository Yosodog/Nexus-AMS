<?php

namespace App\Services;

use App\Models\GrantApplication;
use App\Models\Grants;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Staff management of grant programs, shared by the admin page and the public API
 * so both create, edit and describe grants the same way.
 */
class GrantProgramService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
        private readonly GrantRequirementService $grantRequirementService,
    ) {}

    /**
     * Normalize the stored requirements for display and attach a plain-language summary.
     */
    public function inspectForStaff(Grants $grant): Grants
    {
        $inspection = $this->grantRequirementService->inspect($grant->validation_rules);

        if ($inspection['errors'] !== []) {
            Log::warning('Grant has malformed stored validation rules.', [
                'grant_id' => $grant->id,
                'errors' => $inspection['errors'],
            ]);
        }

        $grant->validation_rules = $inspection['normalized'];
        $grant->setAttribute(
            'requirement_summary',
            $inspection['errors'] !== []
                ? ['Stored grant requirements are invalid and need to be re-saved.']
                : $this->grantRequirementService->summarize($inspection['normalized'])
        );

        return $grant;
    }

    /**
     * Application columns staff may read. The internal note is only selected for staff who manage grants.
     *
     * @return list<string>
     */
    public function staffApplicationColumns(bool $canManageGrants): array
    {
        $columns = array_merge([
            'id',
            'grant_id',
            'program_name_snapshot',
            'program_version_snapshot',
            'nation_id',
            'account_id',
            'status',
            'decision_reason_code',
            'decision_explanation',
            'reviewed_by_user_id',
            'submitted_at',
            'approved_at',
            'denied_at',
            'decided_at',
            'disbursed_at',
            'created_at',
            'updated_at',
        ], GrantApplication::PAYOUT_COLUMNS);

        if ($canManageGrants) {
            $columns[] = 'decision_internal_note';
        }

        return $columns;
    }

    /**
     * @param  array<string, mixed>  $validated  Output of StoreGrantRequest.
     */
    public function create(array $validated): Grants
    {
        $grant = new Grants;
        $this->fill($grant, $validated);
        $grant->save();

        $this->auditLogger->success(
            category: 'grants',
            action: 'grant_created',
            subject: $grant,
            context: [
                'data' => $grant->only(['name', 'slug', 'description', 'money', 'is_one_time', 'is_enabled', 'validation_rules']),
            ],
            message: 'Grant created.'
        );

        return $grant;
    }

    /**
     * @param  array<string, mixed>  $validated  Output of UpdateGrantRequest.
     */
    public function update(Grants $grant, array $validated): Grants
    {
        return $this->saveVersioned($grant, fn () => $this->fill($grant, $validated));
    }

    /**
     * Flip whether members can apply for the grant. Counts as an edit: the program version goes up.
     */
    public function toggle(Grants $grant): Grants
    {
        return $this->saveVersioned($grant, function () use ($grant): void {
            $grant->is_enabled = ! $grant->is_enabled;
        });
    }

    /**
     * @return list<string>
     */
    private function versionedFields(): array
    {
        return array_merge(
            ['name', 'description', 'money', 'is_one_time', 'is_enabled', 'validation_rules'],
            PWHelperService::resources(false),
        );
    }

    /**
     * @param  callable(): void  $mutate
     */
    private function saveVersioned(Grants $grant, callable $mutate): Grants
    {
        $versionedFields = $this->versionedFields();
        $before = $grant->only(array_merge($versionedFields, ['version']));

        $mutate();

        if ($grant->isDirty($versionedFields)) {
            $grant->version = max(1, (int) $grant->version) + 1;
        }

        $grant->save();

        $after = $grant->only(array_merge($versionedFields, ['version']));
        $changes = [];

        foreach ($after as $field => $value) {
            if ($this->valuesDiffer($before[$field] ?? null, $value)) {
                $changes[$field] = [
                    'from' => $before[$field] ?? null,
                    'to' => $value,
                ];
            }
        }

        $this->auditLogger->recordAfterCommit(
            category: 'grants',
            action: 'grant_updated',
            outcome: 'success',
            severity: 'warning',
            subject: $grant,
            context: [
                'changes' => $changes,
            ],
            message: 'Grant updated.'
        );

        return $grant;
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function fill(Grants $grant, array $validated): void
    {
        $grant->name = $validated['name'];
        $grant->slug = Str::slug($grant->name);
        $grant->description = $validated['description'];
        $grant->money = $validated['money'] ?? 0;

        foreach (PWHelperService::resources(false) as $resource) {
            $grant->$resource = $validated[$resource] ?? 0;
        }

        $grant->validation_rules = $this->grantRequirementService->normalize($validated['validation_rules'] ?? null);
        $grant->is_one_time = filter_var($validated['is_one_time'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $grant->is_enabled = filter_var($validated['is_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
    }

    private function valuesDiffer(mixed $before, mixed $after): bool
    {
        return $this->normalizeComparableValue($before) !== $this->normalizeComparableValue($after);
    }

    private function normalizeComparableValue(mixed $value): string
    {
        if (is_array($value)) {
            return json_encode($value, JSON_THROW_ON_ERROR);
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if ($value === null) {
            return '';
        }

        return (string) $value;
    }
}
