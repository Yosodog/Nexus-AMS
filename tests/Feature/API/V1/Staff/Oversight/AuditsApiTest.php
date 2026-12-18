<?php

namespace Tests\Feature\API\V1\Staff\Oversight;

use App\Enums\AuditEvaluationStatus;
use App\Enums\AuditPriority;
use App\Enums\AuditTargetType;
use App\Jobs\RunAuditRuleJob;
use App\Jobs\RunAuditsJob;
use App\Models\AuditResult;
use App\Models\AuditRule;
use App\Models\Nation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class AuditsApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const READ = ['staff-oversight:read'];

    private const WRITE = ['staff-oversight:write'];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
    }

    public function test_the_overview_returns_counts_rules_and_findings_that_need_attention(): void
    {
        $viewer = $this->admin(['view-audits']);
        $rule = $this->rule(['name' => 'Military readiness', 'priority' => AuditPriority::High]);
        $this->rule(['name' => 'Parked rule', 'priority' => AuditPriority::Low, 'enabled' => false]);
        $nation = Nation::factory()->create(['nation_name' => 'Lovelace', 'leader_name' => 'Ada']);
        $finding = $this->finding($rule, $nation, ['due_at' => now()->subDay()]);

        $response = $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audits')
            ->assertOk()
            ->assertJsonPath('data.summary', [
                'total_rules' => 2,
                'enabled_rules' => 1,
                'unhealthy_rules' => 0,
                'violations_total' => 1,
                'violations_by_priority' => ['high' => 1],
                'violations_by_target' => ['nation' => 1],
                'overdue_findings' => 1,
            ])
            ->assertJsonCount(2, 'data.rules')
            ->assertJsonCount(1, 'data.attention_findings')
            ->assertJsonPath('data.attention_findings.0.id', $finding->id)
            ->assertJsonPath('data.attention_findings.0.rule.name', 'Military readiness')
            ->assertJsonPath('data.attention_findings.0.nation.nation_name', 'Lovelace')
            ->assertJsonPath('data.attention_findings.0.overdue', true);

        $this->assertSame([
            'id' => $rule->id,
            'name' => 'Military readiness',
            'target_type' => 'nation',
            'priority' => 'high',
            'enabled' => true,
            'revision' => 1,
            'plain_language_summary' => 'Alert when all of: Score is greater than 1,000 score.',
            'violations_count' => 1,
            'last_evaluation' => [
                'status' => 'success',
                'label' => 'Healthy',
                'error' => null,
                'evaluated_at' => $rule->last_evaluated_at->toIso8601String(),
            ],
        ], $response->json('data.rules.0'));
    }

    public function test_audit_reads_need_the_scope_an_administrator_and_the_view_permission(): void
    {
        $viewer = $this->admin(['view-audits']);
        $rule = $this->rule();

        foreach (['/api/v1/admin/audits', '/api/v1/admin/audits/rules', "/api/v1/admin/audits/rules/{$rule->id}", "/api/v1/admin/audits/rules/{$rule->id}/violations", '/api/v1/admin/audits/city-builds'] as $path) {
            $this->withApiToken($viewer, ['staff-content:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-oversight:read');

            $this->withApiToken($this->createVerifiedUser(), self::READ)->getJson($path)->assertForbidden();
            $this->withApiToken($this->admin(), self::READ)->getJson($path)->assertForbidden();
            $this->withApiToken($viewer, self::READ)->getJson($path)->assertOk();
        }
    }

    public function test_audit_writes_need_the_write_scope_and_the_manage_permission(): void
    {
        $viewer = $this->admin(['view-audits']);
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $rule = $this->rule();
        $finding = $this->finding($rule, Nation::factory()->create());

        $writes = [
            ['postJson', '/api/v1/admin/audits/run'],
            ['postJson', '/api/v1/admin/audits/notify'],
            ['postJson', '/api/v1/admin/audits/rules'],
            ['postJson', '/api/v1/admin/audits/rules/preview'],
            ['putJson', "/api/v1/admin/audits/rules/{$rule->id}"],
            ['deleteJson', "/api/v1/admin/audits/rules/{$rule->id}"],
            ['patchJson', "/api/v1/admin/audits/results/{$finding->id}/remediation"],
            ['postJson', '/api/v1/admin/audits/city-builds/recommendations'],
            ['postJson', '/api/v1/admin/audits/city-builds/1/recommendation'],
        ];

        foreach ($writes as [$method, $path]) {
            $this->withApiToken($manager, self::READ)
                ->{$method}($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-oversight:write');

            $this->withApiToken($viewer, self::WRITE)->{$method}($path)->assertForbidden();
            $this->withApiToken($this->createVerifiedUser(), self::WRITE)->{$method}($path)->assertForbidden();
        }

        $this->assertTrue($rule->fresh()->enabled);
        Queue::assertNothingPushed();
    }

    public function test_the_rule_list_filters_and_hides_editor_fields_from_viewers(): void
    {
        $viewer = $this->admin(['view-audits']);
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $rule = $this->rule(['name' => 'Score ceiling', 'priority' => AuditPriority::High]);
        $this->rule(['name' => 'City power', 'priority' => AuditPriority::Low, 'enabled' => false]);

        $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audits/rules?priority=high&enabled=1&search=ceiling')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rule->id)
            ->assertJsonPath('data.0.violations_count', 0)
            ->assertJsonPath('meta.total', 1)
            ->assertJsonMissingPath('data.0.definition')
            ->assertJsonMissingPath('data.0.admin_notes')
            ->assertJsonMissingPath('data.0.description')
            ->assertJsonMissingPath('data.0.remediation_guidance');

        $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audits/rules?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Score ceiling')
            ->assertJsonPath('meta.total', 2);

        $this->withApiToken($viewer, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.name', 'Score ceiling')
            ->assertJsonMissingPath('data.definition')
            ->assertJsonMissingPath('data.admin_notes');

        $this->withApiToken($manager, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.definition', $this->definition())
            ->assertJsonPath('data.admin_notes', 'Internal policy note.')
            ->assertJsonPath('data.description', 'Review nations over the score threshold.')
            ->assertJsonPath('data.remediation_guidance', 'Reduce score or request a waiver.')
            ->assertJsonStructure(['data' => ['definition_fingerprint']]);

        $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audits/rules?priority=urgent')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('priority');

        $this->withApiToken($viewer, self::READ)
            ->getJson('/api/v1/admin/audits/rules/999999')
            ->assertNotFound();
    }

    public function test_violations_list_a_rules_current_findings_with_evidence(): void
    {
        $viewer = $this->admin(['view-audits']);
        $rule = $this->rule();
        $nation = Nation::factory()->create(['nation_name' => 'Lovelace', 'leader_name' => 'Ada']);
        $other = Nation::factory()->create(['nation_name' => 'Babbage', 'leader_name' => 'Charles']);
        $finding = $this->finding($rule, $nation, ['due_at' => now()->subDay(), 'remediation_note' => 'Chased on Discord.']);
        $this->finding($rule, $other, ['acknowledged_at' => now()]);
        $this->finding($rule, Nation::factory()->create(), ['rule_revision' => 0]);

        $response = $this->withApiToken($viewer, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}/violations?due=overdue")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([
            'id' => $finding->id,
            'audit_rule_id' => $rule->id,
            'rule_revision' => 1,
            'target_type' => 'nation',
            'nation_id' => $nation->id,
            'nation' => ['id' => $nation->id, 'nation_name' => 'Lovelace', 'leader_name' => 'Ada'],
            'city_id' => null,
            'city' => null,
            'summary' => 'Alert when score is greater than 1,000 score.',
            'evidence' => [[
                'scope' => 'criteria',
                'condition' => 'Score is greater than 1,000 score',
                'observed_display' => '2,400 score',
                'expected_display' => '1,000 score',
                'matched' => true,
            ]],
            'acknowledged_at' => null,
            'snoozed' => false,
            'waived_until' => null,
            'waived' => false,
            'due_at' => $finding->due_at->toIso8601String(),
            'overdue' => true,
            'remediation_note' => 'Chased on Discord.',
            'last_evaluated_at' => $finding->last_evaluated_at->toIso8601String(),
        ], $response->json('data.0'));

        $this->withApiToken($viewer, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}/violations")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withApiToken($viewer, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}/violations?acknowledgement=acknowledged&target=Babb")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nation.nation_name', 'Babbage');

        $this->withApiToken($viewer, self::READ)
            ->getJson("/api/v1/admin/audits/rules/{$rule->id}/violations?waiver=expired")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('waiver');
    }

    public function test_a_rule_is_previewed_then_created_with_the_confirmation_token(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $token = $this->createApiToken($manager, self::WRITE);
        $payload = [
            'name' => 'High score review',
            'description' => 'Review nations over the score threshold.',
            'remediation_guidance' => 'Reduce score or request an audit waiver.',
            'admin_notes' => 'Created through the API.',
            'target_type' => 'nation',
            'priority' => 'low',
            'definition' => $this->definition(),
            'enabled' => true,
        ];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/audits/rules', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('impact_confirmation_token');
        $this->assertDatabaseCount('audit_rules', 0);

        $preview = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/audits/rules/preview', [
                'target_type' => 'nation',
                'definition' => $this->definition(),
            ])
            ->assertOk()
            ->assertJsonPath('data.plain_language_summary', 'Alert when all of: Score is greater than 1,000 score.')
            ->assertJsonPath('data.match_count', 0)
            ->assertJsonPath('data.samples', [])
            ->assertJsonStructure(['data' => [
                'definition',
                'plain_language_summary',
                'match_count',
                'sample_limit',
                'samples',
                'warnings',
                'evaluation_time_ms',
                'definition_fingerprint',
                'confirmation_token',
            ]]);

        $created = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/audits/rules', [
                ...$payload,
                'impact_confirmation_token' => $preview->json('data.confirmation_token'),
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'High score review')
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.revision', 1)
            ->assertJsonPath('data.last_evaluation.status', 'pending')
            ->assertJsonPath('data.definition', $this->definition())
            ->assertJsonPath('data.admin_notes', 'Created through the API.');

        $this->assertDatabaseHas('audit_rules', [
            'id' => $created->json('data.id'),
            'name' => 'High score review',
            'priority' => 'low',
            'created_by' => $manager->id,
            'updated_by' => $manager->id,
        ]);
        Queue::assertPushed(RunAuditRuleJob::class, 1);
    }

    public function test_a_confirmation_token_issued_to_another_administrator_is_refused(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $otherManager = $this->admin(['view-audits', 'manage-audits']);

        $confirmation = $this->withApiToken($otherManager, self::WRITE)
            ->postJson('/api/v1/admin/audits/rules/preview', [
                'target_type' => 'nation',
                'definition' => $this->definition(),
            ])
            ->assertOk()
            ->json('data.confirmation_token');

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/rules', [
                'name' => 'Borrowed confirmation',
                'target_type' => 'nation',
                'priority' => 'low',
                'definition' => $this->definition(),
                'enabled' => true,
                'impact_confirmation_token' => $confirmation,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('impact_confirmation_token');

        $this->assertDatabaseCount('audit_rules', 0);
    }

    public function test_rule_writes_are_validated_like_the_admin_form(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/rules', [
                'name' => '',
                'target_type' => 'planet',
                'priority' => 'urgent',
                'definition' => 'not json',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'target_type', 'priority', 'definition']);

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/rules', [
                'name' => 'Unknown field',
                'target_type' => 'nation',
                'priority' => 'low',
                'enabled' => false,
                'definition' => [
                    'schema_version' => 1,
                    'criteria' => ['group' => 'all', 'rules' => [[
                        'id' => '511f1001-2106-4542-aa4d-67ee37df35e1',
                        'field' => 'nation.not_a_field',
                        'operator' => 'gt',
                        'value' => 1,
                    ]]],
                    'exceptions' => ['group' => 'any', 'rules' => []],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('definition');

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/rules/preview', ['target_type' => 'nation'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('definition');

        $this->assertDatabaseCount('audit_rules', 0);
    }

    public function test_a_disabled_rule_can_be_created_and_edited_without_a_confirmation_token(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $token = $this->createApiToken($manager, self::WRITE);

        $ruleId = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/audits/rules', [
                'name' => 'Draft rule',
                'target_type' => 'nation',
                'priority' => 'info',
                'definition' => $this->definition(),
                'enabled' => false,
            ])
            ->assertCreated()
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.last_evaluation.status', 'never_run')
            ->json('data.id');

        $this->withPlainApiToken($token)
            ->putJson("/api/v1/admin/audits/rules/{$ruleId}", [
                'name' => 'Draft rule renamed',
                'description' => 'Now with a description.',
                'target_type' => 'nation',
                'priority' => 'medium',
                'definition' => $this->definition(),
                'enabled' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Draft rule renamed')
            ->assertJsonPath('data.priority', 'medium')
            ->assertJsonPath('data.description', 'Now with a description.')
            ->assertJsonPath('data.revision', 1);

        $this->withPlainApiToken($token)
            ->putJson("/api/v1/admin/audits/rules/{$ruleId}", [
                'name' => 'Draft rule renamed',
                'target_type' => 'nation',
                'priority' => 'medium',
                'definition' => $this->definition(),
                'enabled' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('impact_confirmation_token');

        Queue::assertNotPushed(RunAuditRuleJob::class);
    }

    public function test_deleting_a_rule_disables_it_and_closes_its_findings(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $rule = $this->rule();
        $finding = $this->finding($rule, Nation::factory()->create());

        $this->withApiToken($manager, self::WRITE)
            ->deleteJson("/api/v1/admin/audits/rules/{$rule->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $rule->id)
            ->assertJsonPath('data.enabled', false)
            ->assertJsonPath('data.violations_count', 0)
            ->assertJsonPath('data.last_evaluation.status', 'never_run');

        $this->assertDatabaseHas('audit_rules', ['id' => $rule->id, 'enabled' => false, 'updated_by' => $manager->id]);
        $this->assertDatabaseMissing('audit_results', ['id' => $finding->id]);
        $this->assertDatabaseHas('audit_result_events', [
            'audit_rule_id' => $rule->id,
            'event_type' => 'rule_disabled',
            'actor_user_id' => $manager->id,
        ]);
    }

    public function test_running_audits_queues_the_job_and_notify_explains_the_daily_digest(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/run')
            ->assertAccepted()
            ->assertExactJson(['data' => [
                'queued' => true,
                'message' => 'Audit run queued. Violations will refresh after processing.',
            ]]);

        Queue::assertPushed(RunAuditsJob::class, 1);

        $this->withApiToken($manager, self::WRITE)
            ->postJson('/api/v1/admin/audits/notify')
            ->assertOk()
            ->assertExactJson(['data' => [
                'sent' => false,
                'message' => 'Audit reminders are delivered automatically in the daily digest.',
            ]]);

        Queue::assertPushed(RunAuditsJob::class, 1);
    }

    public function test_remediation_sets_the_due_date_waiver_and_note(): void
    {
        $manager = $this->admin(['view-audits', 'manage-audits']);
        $token = $this->createApiToken($manager, self::WRITE);
        $rule = $this->rule();
        $nation = Nation::factory()->create();
        $finding = $this->finding($rule, $nation);
        $dueAt = now()->addDays(3)->startOfSecond();
        $waivedUntil = now()->addDays(7)->startOfSecond();

        $this->withPlainApiToken($token)
            ->patchJson("/api/v1/admin/audits/results/{$finding->id}/remediation", [
                'due_at' => $dueAt->toIso8601String(),
                'waived_until' => $waivedUntil->toIso8601String(),
                'remediation_note' => '<b>Agreed</b> a week to rebuild.',
            ])
            ->assertOk()
            ->assertJsonPath('data.id', $finding->id)
            ->assertJsonPath('data.due_at', $dueAt->toIso8601String())
            ->assertJsonPath('data.waived_until', $waivedUntil->toIso8601String())
            ->assertJsonPath('data.waived', true)
            ->assertJsonPath('data.remediation_note', 'Agreed a week to rebuild.')
            ->assertJsonPath('data.rule.id', $rule->id);

        $this->assertDatabaseHas('audit_results', ['id' => $finding->id, 'waived_by_user_id' => $manager->id]);
        $this->assertDatabaseHas('audit_result_events', [
            'audit_result_id' => $finding->id,
            'event_type' => 'waived',
            'actor_user_id' => $manager->id,
        ]);

        $this->withPlainApiToken($token)
            ->patchJson("/api/v1/admin/audits/results/{$finding->id}/remediation", ['clear_waiver' => true])
            ->assertOk()
            ->assertJsonPath('data.waived', false)
            ->assertJsonPath('data.waived_until', null)
            ->assertJsonPath('data.due_at', null);

        $this->withPlainApiToken($token)
            ->patchJson("/api/v1/admin/audits/results/{$finding->id}/remediation", [
                'waived_until' => now()->subDay()->toIso8601String(),
                'remediation_note' => str_repeat('a', 501),
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['waived_until', 'remediation_note']);

        $this->withPlainApiToken($token)
            ->patchJson('/api/v1/admin/audits/results/999999/remediation', [])
            ->assertNotFound();
    }

    public function test_every_audit_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.audits.', 'api.v1.staff.audit-rules.');
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions = []): User
    {
        $admin = $this->createVerifiedAdmin();

        return $permissions === [] ? $admin : $this->grantPermissions($admin, $permissions);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function rule(array $overrides = []): AuditRule
    {
        return AuditRule::query()->create([
            'name' => 'Score threshold',
            'description' => 'Review nations over the score threshold.',
            'remediation_guidance' => 'Reduce score or request a waiver.',
            'admin_notes' => 'Internal policy note.',
            'target_type' => AuditTargetType::Nation,
            'priority' => AuditPriority::Medium,
            'definition' => $this->definition(),
            'revision' => 1,
            'enabled' => true,
            'last_evaluation_status' => AuditEvaluationStatus::Success,
            'last_evaluated_at' => now()->subHour(),
            ...$overrides,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function finding(AuditRule $rule, Nation $nation, array $overrides = []): AuditResult
    {
        return AuditResult::query()->create([
            'audit_rule_id' => $rule->id,
            'rule_revision' => $rule->revision,
            'target_type' => AuditTargetType::Nation,
            'target_key' => 'nation:'.$nation->id,
            'nation_id' => $nation->id,
            'details' => [
                'rule_revision' => $rule->revision,
                'summary' => 'Alert when score is greater than 1,000 score.',
                'evidence' => [[
                    'scope' => 'criteria',
                    'condition' => 'Score is greater than 1,000 score',
                    'field' => 'nation.score',
                    'observed' => 2400,
                    'observed_display' => '2,400 score',
                    'expected' => 1000,
                    'expected_display' => '1,000 score',
                    'matched' => true,
                    'member_safe' => false,
                ]],
                'evaluated_at' => now()->toIso8601String(),
            ],
            'first_detected_at' => now()->subDay(),
            'last_evaluated_at' => now()->subMinutes(5),
            ...$overrides,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(): array
    {
        return [
            'schema_version' => 1,
            'criteria' => [
                'group' => 'all',
                'rules' => [[
                    'id' => '511f1001-2106-4542-aa4d-67ee37df35e1',
                    'field' => 'nation.score',
                    'operator' => 'gt',
                    'value' => 1000,
                ]],
            ],
            'exceptions' => [
                'group' => 'any',
                'rules' => [],
            ],
        ];
    }
}
