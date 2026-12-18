<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Models\Nation;
use App\Models\PayrollGrade;
use App\Models\PayrollMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffPayrollApiTest extends FeatureTestCase
{
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const SCOPES = [self::WRITE, self::PAYOUTS];

    protected function setUp(): void
    {
        parent::setUp();

        $this->useAlliance();
    }

    public function test_payroll_overview_lists_grades_members_and_totals(): void
    {
        $nation = $this->createNation();
        $grade = PayrollGrade::factory()->create(['name' => 'Officer', 'weekly_amount' => 700000]);
        $disabled = PayrollGrade::factory()->create(['name' => 'Retired', 'weekly_amount' => 70, 'is_enabled' => false]);
        $member = PayrollMember::factory()->create(['nation_id' => $nation->id, 'payroll_grade_id' => $grade->id]);
        PayrollMember::factory()->create(['nation_id' => $this->createNation()->id, 'payroll_grade_id' => $disabled->id]);

        $response = $this->withApiToken($this->staff(['view_payroll']), [self::READ])
            ->getJson('/api/v1/admin/payroll')
            ->assertOk()
            ->assertJsonPath('data.weekly_total', 700000)
            ->assertJsonPath('data.daily_total', 100000)
            ->assertJsonCount(2, 'data.grades')
            ->assertJsonCount(2, 'data.members');

        $this->assertSame([
            'id' => $grade->id,
            'name' => 'Officer',
            'weekly_amount' => 700000,
            'daily_amount' => 100000,
            'is_enabled' => true,
            'created_at' => $grade->created_at->toIso8601String(),
            'updated_at' => $grade->updated_at->toIso8601String(),
        ], $response->json('data.grades.0'));

        $this->assertSame([
            'id' => $member->id,
            'nation_id' => $nation->id,
            'payroll_grade_id' => $grade->id,
            'is_active' => true,
            'nation' => [
                'id' => $nation->id,
                'nation_name' => $nation->nation_name,
                'leader_name' => $nation->leader_name,
                'alliance_id' => self::ALLIANCE_ID,
                'alliance_name' => null,
            ],
            'grade' => ['id' => $grade->id, 'name' => 'Officer', 'weekly_amount' => 700000, 'is_enabled' => true],
            'created_at' => $member->created_at->toIso8601String(),
            'updated_at' => $member->updated_at->toIso8601String(),
        ], $response->json('data.members.0'));
    }

    public function test_grades_can_be_created_updated_and_deleted_with_the_admin_page_rules(): void
    {
        $this->enableDangerousEndpoints();
        $editor = $this->staff(['edit_payroll']);

        $id = $this->withApiToken($editor, self::SCOPES)
            ->postJson('/api/v1/admin/payroll/grades', ['name' => 'Banker', 'weekly_amount' => 1400000], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.name', 'Banker')
            ->assertJsonPath('data.weekly_amount', 1400000)
            ->assertJsonPath('data.daily_amount', 200000)
            ->assertJsonPath('data.is_enabled', true)
            ->json('data.id');

        $this->assertDatabaseHas('payroll_grades', ['id' => $id, 'name' => 'Banker', 'created_by' => $editor->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll_grade_created', 'actor_id' => $editor->id]);

        $this->withApiToken($editor, self::SCOPES)
            ->postJson('/api/v1/admin/payroll/grades', ['name' => 'Banker', 'weekly_amount' => -1], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'weekly_amount']);

        $this->withApiToken($editor, self::SCOPES)
            ->putJson("/api/v1/admin/payroll/grades/{$id}", ['name' => 'Senior Banker', 'weekly_amount' => 2100000, 'is_enabled' => true], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.name', 'Senior Banker')
            ->assertJsonPath('data.daily_amount', 300000)
            ->assertJsonPath('data.is_enabled', true);

        // As on the admin form, leaving is_enabled out of an update switches the grade off.
        $this->withApiToken($editor, self::SCOPES)
            ->putJson("/api/v1/admin/payroll/grades/{$id}", ['name' => 'Senior Banker', 'weekly_amount' => 2100000], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.is_enabled', false);

        $this->withApiToken($editor, self::SCOPES)
            ->deleteJson("/api/v1/admin/payroll/grades/{$id}", [], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        $this->assertSoftDeleted('payroll_grades', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll_grade_deleted', 'actor_id' => $editor->id]);
    }

    public function test_members_can_be_added_changed_and_taken_off_payroll(): void
    {
        $this->enableDangerousEndpoints();
        $editor = $this->staff(['edit_payroll']);
        $nation = $this->createNation();
        $outsider = Nation::factory()->create(['id' => 779_950]);
        $grade = PayrollGrade::factory()->create();
        $otherGrade = PayrollGrade::factory()->create();

        $this->withApiToken($editor, self::SCOPES)
            ->postJson('/api/v1/admin/payroll/members', ['nation_id' => $outsider->id, 'payroll_grade_id' => $grade->id], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('nation_id');

        $id = $this->withApiToken($editor, self::SCOPES)
            ->postJson('/api/v1/admin/payroll/members', ['nation_id' => $nation->id, 'payroll_grade_id' => $grade->id], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.nation_id', $nation->id)
            ->assertJsonPath('data.payroll_grade_id', $grade->id)
            ->assertJsonPath('data.is_active', true)
            ->assertJsonPath('data.grade.id', $grade->id)
            ->json('data.id');

        $this->assertDatabaseHas('payroll_members', ['id' => $id, 'created_by' => $editor->id]);

        $this->withApiToken($editor, self::SCOPES)
            ->putJson("/api/v1/admin/payroll/members/{$id}", ['payroll_grade_id' => $otherGrade->id], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('is_active');

        $this->withApiToken($editor, self::SCOPES)
            ->putJson("/api/v1/admin/payroll/members/{$id}", ['payroll_grade_id' => $otherGrade->id, 'is_active' => true], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.payroll_grade_id', $otherGrade->id)
            ->assertJsonPath('data.is_active', true);

        $this->withApiToken($editor, self::SCOPES)
            ->deleteJson("/api/v1/admin/payroll/members/{$id}", [], $this->idempotencyKey())
            ->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('payroll_members', ['id' => $id, 'is_active' => false]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payroll_member_removed', 'actor_id' => $editor->id]);
    }

    public function test_payroll_needs_the_matching_scope_and_permission(): void
    {
        $grade = PayrollGrade::factory()->create();
        $member = PayrollMember::factory()->create(['nation_id' => $this->createNation()->id, 'payroll_grade_id' => $grade->id]);

        $this->withApiToken($this->staff(['edit_payroll']), [self::READ])->getJson('/api/v1/admin/payroll')->assertForbidden();
        $this->withApiToken($this->createVerifiedUser(), [self::READ])->getJson('/api/v1/admin/payroll')->assertForbidden();
        $this->withApiToken($this->staff(['view_payroll']), [self::WRITE])->getJson('/api/v1/admin/payroll')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->enableDangerousEndpoints();
        $viewer = $this->staff(['view_payroll']);
        $editorWithReadToken = $this->staff(['edit_payroll']);

        foreach ($this->payrollWrites($grade, $member) as [$method, $uri, $payload]) {
            $this->withApiToken($viewer, self::SCOPES)
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden();
            $this->withApiToken($editorWithReadToken, [self::READ, self::PAYOUTS])
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', self::WRITE);
        }

        $this->assertSame($grade->name, $grade->fresh()->name);
        $this->assertTrue($member->fresh()->is_active);
        $this->assertDatabaseCount('payroll_grades', 2);
        $this->assertDatabaseCount('payroll_members', 1);
    }

    public function test_every_payroll_change_is_guarded_as_a_dangerous_endpoint(): void
    {
        $grade = PayrollGrade::factory()->create(['name' => 'Officer', 'weekly_amount' => 700000]);
        $member = PayrollMember::factory()->create(['nation_id' => $this->createNation()->id, 'payroll_grade_id' => $grade->id]);
        $editor = $this->staff(['edit_payroll']);

        foreach ($this->payrollWrites($grade, $member) as [$method, $uri, $payload]) {
            $this->withApiToken($editor, self::SCOPES)
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden()
                ->assertJsonPath('code', 'dangerous_endpoints_disabled');
        }

        $this->enableDangerousEndpoints();

        foreach ($this->payrollWrites($grade, $member) as [$method, $uri, $payload]) {
            $this->withApiToken($this->staff(['edit_payroll']), [self::WRITE])
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', self::PAYOUTS);

            $this->withApiToken($this->staff([]), self::SCOPES)
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden();

            $this->withApiToken($this->createVerifiedUser(), self::SCOPES)
                ->json($method, $uri, $payload, $this->idempotencyKey())
                ->assertForbidden();

            $this->withApiToken($this->staff(['edit_payroll']), self::SCOPES)
                ->json($method, $uri, $payload)
                ->assertStatus(400)
                ->assertJsonPath('code', 'idempotency_key_required');
        }

        $grade->refresh();
        $member->refresh();
        $this->assertSame('Officer', $grade->name);
        $this->assertSame(700000.0, (float) $grade->weekly_amount);
        $this->assertNull($grade->deleted_at);
        $this->assertSame($grade->id, $member->payroll_grade_id);
        $this->assertTrue($member->is_active);
        $this->assertDatabaseCount('payroll_grades', 2);
        $this->assertDatabaseCount('payroll_members', 1);
        $this->assertDatabaseMissing('audit_logs', ['category' => 'payroll']);
    }

    public function test_replaying_a_payroll_change_returns_the_first_response(): void
    {
        $this->enableDangerousEndpoints();
        $token = $this->createApiToken($this->staff(['edit_payroll']), self::SCOPES);
        $key = $this->idempotencyKey('grade-1');
        $payload = ['name' => 'Banker', 'weekly_amount' => 1400000];

        $first = $this->withPlainApiToken($token)->postJson('/api/v1/admin/payroll/grades', $payload, $key)->assertCreated();

        $this->withPlainApiToken($token)->postJson('/api/v1/admin/payroll/grades', $payload, $key)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertDatabaseCount('payroll_grades', 1);
    }

    /**
     * Every payroll write, with a body that would change something if it were let through.
     *
     * @return list<array{0: string, 1: string, 2: array<string, mixed>}>
     */
    private function payrollWrites(PayrollGrade $grade, PayrollMember $member): array
    {
        $otherGrade = PayrollGrade::query()->where('id', '!=', $grade->id)->first()
            ?? PayrollGrade::factory()->create(['name' => 'Other grade']);

        return [
            ['POST', '/api/v1/admin/payroll/grades', ['name' => 'Jackpot', 'weekly_amount' => 9_000_000_000]],
            ['PUT', "/api/v1/admin/payroll/grades/{$grade->id}", ['name' => 'Jackpot', 'weekly_amount' => 9_000_000_000, 'is_enabled' => true]],
            ['DELETE', "/api/v1/admin/payroll/grades/{$grade->id}", []],
            ['POST', '/api/v1/admin/payroll/members', ['nation_id' => $this->createNation()->id, 'payroll_grade_id' => $grade->id]],
            ['PUT', "/api/v1/admin/payroll/members/{$member->id}", ['payroll_grade_id' => $otherGrade->id, 'is_active' => false]],
            ['DELETE', "/api/v1/admin/payroll/members/{$member->id}", []],
        ];
    }
}
