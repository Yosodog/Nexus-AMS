<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Enums\LoanStatus;
use App\Models\AuditLog;
use App\Models\CityGrant;
use App\Models\Grants;
use App\Models\Loan;
use App\Models\ManualDisbursement;
use App\Models\User;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\PWHealthService;
use App\Services\Settings\ApiAccessSettings;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffManualDisbursementsApiTest extends FeatureTestCase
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
        $this->prepareWorkflows();
    }

    public function test_every_manual_disbursement_is_guarded_as_a_dangerous_endpoint(): void
    {
        [, $nation, $account] = $this->memberWithAccount();
        $grant = $this->createGrant();
        $cityGrant = $this->createCityGrant();
        $target = ['nation_id' => $nation->id, 'account_id' => $account->id];

        foreach ([
            ['grants', [...$target, 'grant_id' => $grant->id], 'manage-grants'],
            ['city-grants', [...$target, 'city_grant_id' => $cityGrant->id, 'grant_amount' => 150000], 'manage-city-grants'],
            ['loans', [...$target, 'amount' => 100000, 'interest_rate' => 5, 'term_weeks' => 10], 'manage-loans'],
            ['war-aid', [...$target, 'money' => 50000], 'manage-war-aid'],
        ] as [$path, $payload, $workflowPermission]) {
            app(ApiAccessSettings::class)->setDangerousEndpointsEnabled(false);

            $this->assertDangerousEndpointGuards(
                "/api/v1/admin/manual-disbursements/{$path}",
                $payload,
                ['manage-manual-disbursements', $workflowPermission],
            );
        }

        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_disbursements', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseCount('grant_applications', 0);
        $this->assertDatabaseCount('city_grant_requests', 0);
        $this->assertDatabaseCount('war_aid_requests', 0);
    }

    public function test_a_manual_loan_has_the_same_effects_as_the_admin_page_and_is_never_paid_twice(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->disburser('manage-loans');
        [, $webNation, $webAccount] = $this->memberWithAccount();
        [, $apiNation, $apiAccount] = $this->memberWithAccount();
        $terms = ['amount' => 125000.50, 'interest_rate' => 4.25, 'term_weeks' => 12];

        $this->actingAs($manager, 'web')
            ->from(route('admin.loans'))
            ->post(route('admin.manual-disbursements.loans'), [
                'nation_id' => $webNation->id,
                'account_id' => $webAccount->id,
                'idempotency_key' => (string) Str::uuid(),
                ...$terms,
            ])
            ->assertSessionHas('alert-type', 'success');

        $token = $this->createApiToken($manager, self::SCOPES);
        $payload = ['nation_id' => $apiNation->id, 'account_id' => $apiAccount->id, ...$terms];
        $key = $this->idempotencyKey('loan-1');

        $response = $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', $payload, $key)
            ->assertCreated()
            ->assertJsonPath('data.type', 'loan')
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.record.nation_id', $apiNation->id)
            ->assertJsonPath('data.record.account_id', $apiAccount->id)
            ->assertJsonPath('data.record.status', 'approved')
            ->assertJsonPath('data.record.amount', 125000.5)
            ->assertJsonPath('data.record.interest_rate', 4.25)
            ->assertJsonPath('data.record.term_weeks', 12);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', $payload, $key)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.record.id', $response->json('data.record.id'));

        // Even without the response cache, the stored request identifier stops a second payout.
        Cache::flush();
        $this->useAlliance();
        $this->prepareWorkflows();
        $this->enableDangerousEndpoints();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', $payload, $key)
            ->assertOk()
            ->assertJsonPath('data.created', false)
            ->assertJsonPath('data.record.id', $response->json('data.record.id'));

        $webLoan = Loan::query()->where('account_id', $webAccount->id)->sole();
        $apiLoan = Loan::query()->where('account_id', $apiAccount->id)->sole();
        $compared = ['amount', 'remaining_balance', 'interest_rate', 'term_weeks', 'pending_key', 'scheduled_weekly_payment'];

        $this->assertSame(LoanStatus::Approved, $apiLoan->status);
        $this->assertNull($apiLoan->pending_key);
        $this->assertEquals($webLoan->only($compared), $apiLoan->only($compared));
        $this->assertSame(125000.5, (float) $apiAccount->fresh()->money);
        $this->assertSame((float) $webAccount->fresh()->money, (float) $apiAccount->fresh()->money);
        $this->assertDatabaseCount('loans', 2);
        $this->assertDatabaseCount('manual_disbursements', 2);
        $this->assertDatabaseCount('manual_transactions', 2);
        $this->assertDatabaseHas('manual_disbursements', [
            'type' => ManualDisbursement::TYPE_LOAN,
            'workflow_id' => $apiLoan->id,
            'created_by' => $manager->id,
        ]);
        $this->assertTrue(Str::isUuid(ManualDisbursement::query()->where('workflow_id', $apiLoan->id)->sole()->idempotency_key));
        $this->assertEquals(
            $this->auditShape('loan_disbursed_manual', (string) $webLoan->id),
            $this->auditShape('loan_disbursed_manual', (string) $apiLoan->id),
        );
    }

    public function test_one_idempotency_key_cannot_be_reused_for_a_different_kind_of_disbursement(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->disburser('manage-loans', 'manage-war-aid');
        [, $nation, $account] = $this->memberWithAccount();
        $token = $this->createApiToken($manager, self::SCOPES);
        $key = $this->idempotencyKey('shared-key');
        $target = ['nation_id' => $nation->id, 'account_id' => $account->id];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', [...$target, 'amount' => 1000, 'interest_rate' => 1, 'term_weeks' => 4], $key)
            ->assertCreated();

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/war-aid', [...$target, 'money' => 5000], $key)
            ->assertStatus(422)
            ->assertJsonValidationErrors('idempotency_key');

        $this->assertSame(1000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('war_aid_requests', 0);
    }

    public function test_manual_grant_city_grant_and_war_aid_credit_the_account_once(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->disburser('manage-grants', 'manage-city-grants', 'manage-war-aid');
        $token = $this->createApiToken($manager, self::SCOPES);
        $grant = $this->createGrant();
        $cityGrant = $this->createCityGrant();

        [, $grantNation, $grantAccount] = $this->memberWithAccount();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/grants', [
                'grant_id' => $grant->id,
                'nation_id' => $grantNation->id,
                'account_id' => $grantAccount->id,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'grant')
            ->assertJsonPath('data.created', true)
            ->assertJsonPath('data.record.status', 'approved')
            ->assertJsonPath('data.record.grant_id', $grant->id)
            ->assertJsonPath('data.record.grant_name', 'Manual Growth Grant');
        $this->assertSame(100000.0, (float) $grantAccount->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'grant_disbursed_manual', 'actor_id' => $manager->id]);

        [, $cityNation, $cityAccount] = $this->memberWithAccount();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/city-grants', [
                'city_grant_id' => $cityGrant->id,
                'nation_id' => $cityNation->id,
                'account_id' => $cityAccount->id,
                'grant_amount' => 150000,
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'city_grant')
            ->assertJsonPath('data.record.status', 'approved')
            ->assertJsonPath('data.record.city_number', 12)
            ->assertJsonPath('data.record.grant_amount', 150000);
        $this->assertSame(150000.0, (float) $cityAccount->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'city_grant_disbursed_manual', 'actor_id' => $manager->id]);

        [, $aidNation, $aidAccount] = $this->memberWithAccount();
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/war-aid', [
                'nation_id' => $aidNation->id,
                'account_id' => $aidAccount->id,
                'money' => 50000,
                'munitions' => 300,
                'note' => 'Counter support',
            ], $this->idempotencyKey())
            ->assertCreated()
            ->assertJsonPath('data.type', 'war_aid')
            ->assertJsonPath('data.record.status', 'approved')
            ->assertJsonPath('data.record.note', 'Counter support')
            ->assertJsonPath('data.record.resources.money', 50000)
            ->assertJsonPath('data.record.resources.munitions', 300);
        $this->assertSame(50000.0, (float) $aidAccount->fresh()->money);
        $this->assertSame(300.0, (float) $aidAccount->fresh()->munitions);
        $this->assertDatabaseHas('audit_logs', ['action' => 'war_aid_disbursed_manual', 'actor_id' => $manager->id]);

        $this->assertDatabaseCount('manual_disbursements', 3);
    }

    public function test_self_disbursement_is_refused_even_with_the_bypass_permission(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->disburser('manage-loans', 'bypass-self-restrictions');
        $ownAccount = $this->createAccount($manager->nation);

        $this->withApiToken($manager, self::SCOPES)
            ->postJson('/api/v1/admin/manual-disbursements/loans', [
                'nation_id' => $manager->nation_id,
                'account_id' => $ownAccount->id,
                'amount' => 100000,
                'interest_rate' => 5,
                'term_weeks' => 10,
            ], $this->idempotencyKey())
            ->assertForbidden();

        $this->assertSame(0.0, (float) $ownAccount->fresh()->money);
        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseCount('manual_disbursements', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_input_is_validated_and_refusals_roll_everything_back(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->disburser('manage-loans', 'manage-grants', 'manage-war-aid');
        [, $nation, $account] = $this->memberWithAccount();
        [, , $foreignAccount] = $this->memberWithAccount();
        $token = $this->createApiToken($manager, self::SCOPES);
        $target = ['nation_id' => $nation->id, 'account_id' => $account->id];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', [...$target, 'amount' => 0, 'interest_rate' => 150, 'term_weeks' => 99], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors(['amount', 'interest_rate', 'term_weeks']);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/loans', [
                'nation_id' => $nation->id,
                'account_id' => $foreignAccount->id,
                'amount' => 1000,
                'interest_rate' => 1,
                'term_weeks' => 4,
            ], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('account_id');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/war-aid', $target, $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('money');

        $disabledGrant = $this->createGrant(['is_enabled' => false, 'slug' => 'disabled-grant']);
        $this->withPlainApiToken($token)
            ->postJson('/api/v1/admin/manual-disbursements/grants', [...$target, 'grant_id' => $disabledGrant->id], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonPath('code', 'request_rejected');

        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertSame(0.0, (float) $foreignAccount->fresh()->money);
        $this->assertDatabaseCount('loans', 0);
        $this->assertDatabaseCount('grant_applications', 0);
        $this->assertDatabaseCount('war_aid_requests', 0);
        $this->assertDatabaseCount('manual_disbursements', 0);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_nothing_is_disbursed_while_the_game_api_is_down(): void
    {
        $this->enableDangerousEndpoints();
        [, $nation, $account] = $this->memberWithAccount();
        Cache::forever(PWHealthService::CACHE_KEY_STATUS, false);

        $this->withApiToken($this->disburser('manage-loans'), self::SCOPES)
            ->postJson('/api/v1/admin/manual-disbursements/loans', [
                'nation_id' => $nation->id,
                'account_id' => $account->id,
                'amount' => 1000,
                'interest_rate' => 1,
                'term_weeks' => 4,
            ], $this->idempotencyKey())
            ->assertStatus(503)
            ->assertJsonPath('code', 'game_api_unavailable');

        $this->assertDatabaseCount('loans', 0);
    }

    private function prepareWorkflows(): void
    {
        Notification::fake();
        SettingService::setGrantApprovalsEnabled(true);
        SettingService::setLoanApplicationsEnabled(true);
        SettingService::setLoanPaymentsEnabled(true);
        SettingService::setWarAidEnabled(true);
        $this->app->instance(
            AuthoritativeNationMembershipService::class,
            $this->createStub(AuthoritativeNationMembershipService::class),
        );
    }

    private function disburser(string ...$permissions): User
    {
        return $this->staff(['manage-manual-disbursements', ...$permissions]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createGrant(array $overrides = []): Grants
    {
        $grant = new Grants;
        $grant->name = $overrides['name'] ?? 'Manual Growth Grant';
        $grant->slug = $overrides['slug'] ?? 'manual-growth-grant';
        $grant->description = 'Support for growth.';
        $grant->money = 100000;

        foreach (['coal', 'oil', 'uranium', 'iron', 'bauxite', 'lead', 'gasoline', 'munitions', 'steel', 'aluminum', 'food'] as $resource) {
            $grant->{$resource} = 0;
        }

        $grant->validation_rules = [];
        $grant->is_enabled = $overrides['is_enabled'] ?? true;
        $grant->is_one_time = false;
        $grant->save();

        return $grant;
    }

    private function createCityGrant(): CityGrant
    {
        return CityGrant::query()->create([
            'description' => 'Growth support',
            'enabled' => true,
            'grant_amount' => 100,
            'city_number' => 12,
            'requirements' => [],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function auditShape(string $action, string $subjectId): array
    {
        $log = AuditLog::query()->where('action', $action)->where('subject_id', $subjectId)->sole();
        $data = $log->context['data'] ?? [];
        unset($data['nation_id']);

        return [
            ...$log->only(['category', 'action', 'outcome', 'severity', 'message', 'subject_type', 'actor_type', 'actor_id']),
            'data' => $data,
        ];
    }
}
