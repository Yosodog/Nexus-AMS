<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Models\Account;
use App\Models\AuditLog;
use App\Models\ManualTransaction;
use App\Services\PWHelperService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffAccountAdjustmentApiTest extends FeatureTestCase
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

    public function test_adjusting_a_balance_is_guarded_as_a_dangerous_endpoint(): void
    {
        [, , $account] = $this->memberWithAccount(['money' => 1000]);

        $this->assertDangerousEndpointGuards(
            "/api/v1/admin/accounts/{$account->id}/adjustments",
            ['money' => 500, 'note' => 'Guard check'],
            ['manage-accounts'],
        );

        $this->assertSame(1000.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'account_adjusted']);
    }

    public function test_an_adjustment_has_the_same_database_effects_as_the_admin_page(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $webAccount] = $this->memberWithAccount(['money' => 1000, 'steel' => 40]);
        [, , $apiAccount] = $this->memberWithAccount(['money' => 1000, 'steel' => 40]);
        $payload = ['money' => 250.5, 'steel' => -15, 'food' => 3, 'note' => 'Bank correction'];

        $this->actingAs($manager, 'web')
            ->from(route('admin.accounts.view', $webAccount))
            ->post(route('admin.accounts.adjust', $webAccount), ['accountId' => $webAccount->id, ...$payload])
            ->assertSessionHas('alert-type', 'success');

        $response = $this->withApiToken($manager, self::SCOPES)
            ->postJson("/api/v1/admin/accounts/{$apiAccount->id}/adjustments", $payload, $this->idempotencyKey())
            ->assertCreated();

        $webRow = ManualTransaction::query()->where('account_id', $webAccount->id)->sole();
        $apiRow = ManualTransaction::query()->where('account_id', $apiAccount->id)->sole();
        $compared = [...PWHelperService::resources(), 'note', 'admin_id', 'grant_application_id', 'city_grant_request_id'];

        $this->assertSame($manager->id, $apiRow->admin_id);
        $this->assertEquals($webRow->only($compared), $apiRow->only($compared));
        $this->assertEquals($webRow->meta, Arr::except($apiRow->meta, 'correlation_id'));
        $this->assertNull($webRow->correlation_id);
        $this->assertTrue(Str::isUuid($apiRow->correlation_id));
        $this->assertNotNull($apiRow->ip_address);

        foreach (PWHelperService::resources() as $resource) {
            $this->assertSame(
                (float) $webAccount->fresh()->{$resource},
                (float) $apiAccount->fresh()->{$resource},
                "The {$resource} balance differs between the admin page and the API.",
            );
        }

        $this->assertSame(1250.5, (float) $apiAccount->fresh()->money);
        $this->assertSame(25.0, (float) $apiAccount->fresh()->steel);
        $this->assertSame(3.0, (float) $apiAccount->fresh()->food);

        $webAudit = AuditLog::query()->where('action', 'account_adjusted')->where('subject_id', (string) $webAccount->id)->sole();
        $apiAudit = AuditLog::query()->where('action', 'account_adjusted')->where('subject_id', (string) $apiAccount->id)->sole();
        $auditColumns = ['category', 'action', 'outcome', 'severity', 'message', 'subject_type', 'actor_type', 'actor_id'];

        $this->assertSame($webAudit->only($auditColumns), $apiAudit->only($auditColumns));
        $this->assertSame('warning', $apiAudit->severity);
        $this->assertEquals($webAudit->context['data'], $apiAudit->context['data']);
        $this->assertEquals($webAudit->context['related'], [['type' => 'Nation', 'id' => (string) $webAccount->nation_id, 'role' => 'owner']]);
        $this->assertEquals($apiAudit->context['related'], [['type' => 'Nation', 'id' => (string) $apiAccount->nation_id, 'role' => 'owner']]);

        $response
            ->assertJsonPath('data.replayed', false)
            ->assertJsonPath('data.adjustment.id', $apiRow->id)
            ->assertJsonPath('data.adjustment.account_id', $apiAccount->id)
            ->assertJsonPath('data.adjustment.admin_id', $manager->id)
            ->assertJsonPath('data.adjustment.note', 'Bank correction')
            ->assertJsonPath('data.adjustment.changes.money', 250.5)
            ->assertJsonPath('data.adjustment.changes.steel', -15)
            ->assertJsonPath('data.adjustment.balances_before.money', 1000)
            ->assertJsonPath('data.adjustment.balances_after.money', 1250.5)
            ->assertJsonPath('data.account.id', $apiAccount->id)
            ->assertJsonPath('data.account.balances.money', 1250.5)
            ->assertJsonPath('data.account.balances.steel', 25)
            ->assertJsonMissingPath('data.adjustment.ip_address')
            ->assertJsonMissingPath('data.adjustment.meta');
    }

    public function test_replaying_the_same_idempotency_key_does_not_adjust_twice(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $account] = $this->memberWithAccount(['money' => 100]);
        $token = $this->createApiToken($manager, self::SCOPES);
        $uri = "/api/v1/admin/accounts/{$account->id}/adjustments";
        $payload = ['money' => 400, 'note' => 'Retry me'];
        $key = $this->idempotencyKey('adjust-retry-1');

        $first = $this->withPlainApiToken($token)->postJson($uri, $payload, $key)->assertCreated();

        $this->withPlainApiToken($token)->postJson($uri, $payload, $key)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true')
            ->assertJsonPath('data.adjustment.id', $first->json('data.adjustment.id'));

        $this->withPlainApiToken($token)->postJson($uri, ['money' => 9999, 'note' => 'Retry me'], $key)
            ->assertStatus(422)
            ->assertJsonPath('code', 'idempotency_key_reused');

        $this->assertSame(500.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 1);
        $this->assertSame(1, AuditLog::query()->where('action', 'account_adjusted')->count());
    }

    public function test_a_lost_idempotency_cache_still_cannot_adjust_twice(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $account] = $this->memberWithAccount(['money' => 100]);
        [, , $otherAccount] = $this->memberWithAccount(['money' => 100]);
        $token = $this->createApiToken($manager, self::SCOPES);
        $uri = "/api/v1/admin/accounts/{$account->id}/adjustments";
        $payload = ['money' => 400, 'note' => 'Retry me'];
        $key = $this->idempotencyKey('adjust-durable');

        $first = $this->withPlainApiToken($token)->postJson($uri, $payload, $key)->assertCreated();

        Cache::flush();
        $this->useAlliance();
        $this->enableDangerousEndpoints();

        $this->withPlainApiToken($token)->postJson($uri, $payload, $key)
            ->assertOk()
            ->assertJsonPath('data.replayed', true)
            ->assertJsonPath('data.adjustment.id', $first->json('data.adjustment.id'))
            ->assertJsonPath('data.account.balances.money', 500);

        // The stored key belongs to one account and one request body: the same header elsewhere is a new adjustment.
        $this->withPlainApiToken($token)
            ->postJson("/api/v1/admin/accounts/{$otherAccount->id}/adjustments", $payload, $key)
            ->assertCreated()
            ->assertJsonPath('data.replayed', false);

        $this->assertSame(500.0, (float) $account->fresh()->money);
        $this->assertSame(500.0, (float) $otherAccount->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 2);
        $this->assertSame(2, AuditLog::query()->where('action', 'account_adjusted')->count());
    }

    public function test_an_adjustment_is_validated_with_the_admin_page_rules(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        [, , $account] = $this->memberWithAccount(['money' => 100]);
        $uri = "/api/v1/admin/accounts/{$account->id}/adjustments";

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, ['money' => 50], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('note');

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, ['money' => 'lots', 'note' => 'Bad amount'], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('money');

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, ['money' => 50, 'note' => str_repeat('n', 256)], $this->idempotencyKey())
            ->assertStatus(422)
            ->assertJsonValidationErrors('note');

        $this->withApiToken($manager, self::SCOPES)
            ->postJson('/api/v1/admin/accounts/999999/adjustments', ['money' => 50, 'note' => 'Nobody'], $this->idempotencyKey())
            ->assertNotFound();

        $this->assertSame(100.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_staff_cannot_adjust_their_own_account_without_the_bypass_permission(): void
    {
        $this->enableDangerousEndpoints();
        $manager = $this->staff(['manage-accounts']);
        $ownAccount = $this->createAccount($manager->nation, ['money' => 10]);
        $uri = "/api/v1/admin/accounts/{$ownAccount->id}/adjustments";
        $payload = ['money' => 1_000_000, 'note' => 'For me'];

        $this->withApiToken($manager, self::SCOPES)
            ->postJson($uri, $payload, $this->idempotencyKey())
            ->assertForbidden();

        $this->actingAs($manager, 'web')
            ->post(route('admin.accounts.adjust', $ownAccount), ['accountId' => $ownAccount->id, ...$payload])
            ->assertForbidden();

        $this->assertSame(10.0, (float) $ownAccount->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);

        $trusted = $this->staff(['manage-accounts', 'bypass-self-restrictions']);
        $trustedAccount = $this->createAccount($trusted->nation, ['money' => 10]);

        $this->withApiToken($trusted, self::SCOPES)
            ->postJson("/api/v1/admin/accounts/{$trustedAccount->id}/adjustments", ['money' => 5, 'note' => 'Allowed'], $this->idempotencyKey())
            ->assertCreated();

        $this->assertSame(15.0, (float) Account::query()->findOrFail($trustedAccount->id)->money);
    }
}
