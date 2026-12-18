<?php

namespace Tests\Feature\API\V1\Staff\Finance;

use App\Models\AllianceFinanceEntry;
use App\Models\Taxes;
use App\Models\TaxImportCheckpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffFinanceReportsApiTest extends FeatureTestCase
{
    use BuildsStaffFinanceFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-08-20 12:00:00');
        $this->useAlliance();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_tax_dashboard_reports_the_period_trend_and_freshness(): void
    {
        TaxImportCheckpoint::query()->create([
            'alliance_id' => self::ALLIANCE_ID,
            'last_scanned_id' => 10,
            'last_attempted_at' => now()->subMinutes(15),
            'last_succeeded_at' => now()->subMinutes(15),
        ]);
        Taxes::query()->create([
            'id' => 1,
            'date' => '2026-08-19 10:00:00',
            'sender_id' => 123,
            'receiver_id' => self::ALLIANCE_ID,
            'receiver_type' => 2,
            'money' => 3000,
            'steel' => 12,
            'tax_id' => 1,
        ]);

        $response = $this->withApiToken($this->staff(['view-taxes']), [self::READ])
            ->getJson('/api/v1/admin/taxes')
            ->assertOk()
            ->assertJsonPath('data.period.record_count', 1)
            ->assertJsonPath('data.period.total_money', 3000)
            ->assertJsonPath('data.period.average_daily_money', 100)
            ->assertJsonPath('data.period.resource_totals.steel', 12)
            ->assertJsonPath('data.trend.direction', 'new')
            ->assertJsonPath('data.trend.previous_money', 0)
            ->assertJsonPath('data.freshness.status', 'fresh')
            ->assertJsonPath('data.freshness.exceptions', [])
            ->assertJsonMissingPath('data.ledger_filters');

        $this->assertSame(
            ['period', 'trend', 'freshness', 'daily_resource_totals'],
            array_keys($response->json('data')),
        );
        $this->assertSame(
            ['starts_at', 'ends_at', 'record_count', 'total_money', 'average_daily_money', 'resource_totals', 'latest_recorded_at'],
            array_keys($response->json('data.period')),
        );
        $this->assertCount(30, $response->json('data.daily_resource_totals.money'));

        $this->withApiToken($this->staff(['view-taxes', 'view-financial-reports']), [self::READ])
            ->getJson('/api/v1/admin/taxes')
            ->assertOk()
            ->assertJsonPath('data.ledger_filters.direction', 'income')
            ->assertJsonPath('data.ledger_filters.categories', ['tax']);
    }

    public function test_tax_dashboard_needs_its_own_permission(): void
    {
        $this->withApiToken($this->staff(['view-financial-reports']), [self::READ])->getJson('/api/v1/admin/taxes')->assertForbidden();
        $this->withApiToken($this->createVerifiedUser(), [self::READ])->getJson('/api/v1/admin/taxes')->assertForbidden();
        $this->withApiToken($this->staff(['view-taxes']), [self::WRITE])->getJson('/api/v1/admin/taxes')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');
    }

    public function test_ledger_returns_filtered_entries_with_the_range_summary(): void
    {
        [, $nation, $account] = $this->memberWithAccount();
        $grant = $this->createEntry([
            'direction' => AllianceFinanceEntry::DIRECTION_EXPENSE,
            'category' => 'grant',
            'description' => 'Steel rebuilding package',
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'source_type' => 'grant_application',
            'source_id' => 4321,
            'money' => 125.5,
            'steel' => 25,
        ]);
        $this->createEntry(['money' => 500, 'date' => '2026-08-16']);
        $this->createEntry(['money' => 40, 'date' => '2026-07-01']);
        $viewer = $this->staff(['view-financial-reports']);

        $response = $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/finance?from=2026-08-01&to=2026-08-31&per_page=1&sort=amount&sort_direction=asc')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('summary.from', '2026-08-01')
            ->assertJsonPath('summary.to', '2026-08-31')
            ->assertJsonPath('summary.totals.income', 500)
            ->assertJsonPath('summary.totals.expense', 125.5)
            ->assertJsonPath('summary.totals.net', 374.5)
            ->assertJsonPath('summary.filters.sort', 'amount')
            ->assertJsonPath('summary.best_day.date', '2026-08-16')
            ->assertJsonPath('summary.worst_day.date', '2026-08-15')
            ->assertJsonCount(31, 'summary.daily');

        $this->assertSame([
            'id' => $grant->id,
            'date' => '2026-08-15',
            'recorded_at' => $grant->created_at->toIso8601String(),
            'direction' => 'expense',
            'category' => 'grant',
            'category_label' => $response->json('data.0.category_label'),
            'description' => 'Steel rebuilding package',
            'resources' => [
                'money' => 125.5, 'coal' => 0, 'oil' => 0, 'uranium' => 0, 'iron' => 0, 'bauxite' => 0,
                'lead' => 0, 'gasoline' => 0, 'munitions' => 0, 'steel' => 25, 'aluminum' => 0, 'food' => 0,
            ],
            'nation' => ['id' => $nation->id, 'nation_name' => $nation->nation_name, 'leader_name' => $nation->leader_name],
            'account' => ['id' => $account->id, 'name' => 'Primary'],
            'source_type' => 'grant_application',
            'source_id' => 4321,
        ], $response->json('data.0'));

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/finance?from=2026-08-01&to=2026-08-31&direction=expense&resource=steel&categories[]=grant')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $grant->id)
            ->assertJsonPath('summary.filters.direction', 'expense')
            ->assertJsonPath('summary.filters.categories', ['grant'])
            ->assertJsonPath('summary.filters.resource', 'steel')
            ->assertJsonPath('summary.totals.income', 0);
    }

    public function test_ledger_day_lists_every_entry_of_one_day(): void
    {
        $entry = $this->createEntry(['money' => 75]);
        $this->createEntry(['money' => 10, 'date' => '2026-08-16']);
        $viewer = $this->staff(['view-financial-reports']);

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/finance/days/2026-08-15')
            ->assertOk()
            ->assertJsonPath('data.date', '2026-08-15')
            ->assertJsonPath('data.totals.income', 75)
            ->assertJsonPath('data.totals.expense', 0)
            ->assertJsonCount(1, 'data.entries')
            ->assertJsonPath('data.entries.0.id', $entry->id);

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/finance/days/2026-08-15?direction=expense')
            ->assertOk()
            ->assertJsonCount(0, 'data.entries');

        foreach (['2026-02-31', 'yesterday', '20260815'] as $invalid) {
            $this->withApiToken($viewer, [self::READ])
                ->getJson("/api/v1/admin/finance/days/{$invalid}")
                ->assertNotFound()
                ->assertJsonPath('code', 'invalid_date');
        }
    }

    public function test_ledger_validates_filters_and_needs_the_financial_reports_permission(): void
    {
        $viewer = $this->staff(['view-financial-reports']);

        $this->withApiToken($viewer, [self::READ])
            ->getJson('/api/v1/admin/finance?from=08/01/2026&direction=sideways')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from', 'direction']);

        foreach (['/api/v1/admin/finance', '/api/v1/admin/finance/days/2026-08-15'] as $uri) {
            $this->withApiToken($this->staff(['view-taxes', 'view-accounts']), [self::READ])->getJson($uri)->assertForbidden();
            $this->withApiToken($this->createVerifiedUser(), [self::READ])->getJson($uri)->assertForbidden();
            $this->withApiToken($viewer, [self::WRITE])->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createEntry(array $attributes = []): AllianceFinanceEntry
    {
        return AllianceFinanceEntry::query()->create([
            'date' => '2026-08-15',
            'direction' => AllianceFinanceEntry::DIRECTION_INCOME,
            'category' => 'tax',
            'description' => 'Ledger entry',
            'money' => 25,
            ...$attributes,
        ]);
    }
}
