<?php

namespace Tests\Feature\Admin;

use App\Models\AuditLog;
use App\Models\CityGrant;
use App\Models\User;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTestUsers;
use Tests\TestCase;

class CityGrantBulkManagementTest extends TestCase
{
    use BuildsTestUsers;
    use RefreshDatabase;

    private const REQUIREMENTS = [
        'group' => 'all',
        'rules' => [[
            'field' => 'color',
            'operator' => 'eq',
            'value' => 'BLUE',
            'message' => '',
        ]],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setCityAverage(15.0);
        SettingService::setCityAverageUpdatedAt(now());
    }

    public function test_range_creates_missing_cities_and_skips_existing_ones(): void
    {
        $existing = $this->createCityGrant(12, ['grant_amount' => 40]);

        $this->actingAs($this->createAdmin())
            ->post(route('admin.grants.city.create-range'), $this->rangePayload(['city_from' => 11, 'city_to' => 14]))
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHas('alert-type', 'success')
            ->assertSessionHas('alert-message', '3 city grants created. Skipped cities that already have one: 12.');

        $this->assertSame([11, 12, 13, 14], CityGrant::query()->orderBy('city_number')->pluck('city_number')->all());
        $this->assertSame(40, $existing->fresh()->grant_amount);

        $created = CityGrant::query()->where('city_number', 13)->sole();
        $this->assertSame(75, $created->grant_amount);
        $this->assertTrue($created->enabled);
        $this->assertSame('Growth support', $created->description);
        $this->assertSame(self::REQUIREMENTS, $created->requirements);
        $this->assertSame(3, AuditLog::query()->where('action', 'city_grant_created')->count());
    }

    public function test_range_reports_when_every_city_already_has_a_grant(): void
    {
        $this->createCityGrant(11);

        $this->actingAs($this->createAdmin())
            ->post(route('admin.grants.city.create-range'), $this->rangePayload(['city_from' => 11, 'city_to' => 11]))
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHas('alert-type', 'error');

        $this->assertDatabaseCount('city_grants', 1);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidRangeProvider')]
    public function test_invalid_ranges_create_nothing(array $overrides, string $errorKey): void
    {
        $this->actingAs($this->createAdmin())
            ->from(route('admin.grants.city'))
            ->post(route('admin.grants.city.create-range'), $this->rangePayload($overrides))
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHasErrors($errorKey);

        $this->assertDatabaseCount('city_grants', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidRangeProvider(): array
    {
        return [
            'reversed range' => [['city_from' => 14, 'city_to' => 11], 'city_to'],
            'zero start' => [['city_from' => 0], 'city_from'],
            'more than 100 cities' => [['city_from' => 1, 'city_to' => 101], 'city_to'],
            'percentage above limit' => [['grant_amount' => 1001], 'grant_amount'],
            'malformed requirements' => [['requirements_json' => '{invalid'], 'requirements'],
        ];
    }

    public function test_bulk_update_changes_only_the_chosen_fields_on_selected_grants(): void
    {
        $first = $this->createCityGrant(11, ['description' => 'First', 'requirements' => self::REQUIREMENTS]);
        $second = $this->createCityGrant(12, ['description' => 'Second']);
        $unselected = $this->createCityGrant(13);

        $this->actingAs($this->createAdmin())
            ->post(route('admin.grants.city.bulk-update'), [
                'grant_ids' => [$first->id, $second->id],
                'fields' => ['grant_amount', 'enabled'],
                'grant_amount' => 60,
                'enabled' => '0',
                'description' => 'Must be ignored',
                'requirements_json' => '',
            ])
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHas('alert-type', 'success')
            ->assertSessionHas('alert-message', '2 city grants updated.');

        $first->refresh();
        $this->assertSame(60, $first->grant_amount);
        $this->assertFalse($first->enabled);
        $this->assertSame('First', $first->description);
        $this->assertSame(self::REQUIREMENTS, $first->requirements);
        $this->assertSame('Second', $second->fresh()->description);
        $this->assertSame(100, $unselected->fresh()->grant_amount);
        $this->assertTrue($unselected->fresh()->enabled);
    }

    public function test_bulk_update_replaces_and_clears_requirements_when_chosen(): void
    {
        $admin = $this->createAdmin();
        $grant = $this->createCityGrant(11);
        $payload = ['grant_ids' => [$grant->id], 'fields' => ['requirements']];

        $this->actingAs($admin)
            ->post(route('admin.grants.city.bulk-update'), [
                ...$payload,
                'requirements_json' => json_encode(self::REQUIREMENTS, JSON_THROW_ON_ERROR),
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame(self::REQUIREMENTS, $grant->fresh()->requirements);

        $this->actingAs($admin)
            ->post(route('admin.grants.city.bulk-update'), [...$payload, 'requirements_json' => ''])
            ->assertSessionHasNoErrors();
        $this->assertNull($grant->fresh()->requirements);
    }

    public function test_bulk_update_audits_only_grants_that_changed(): void
    {
        $changed = $this->createCityGrant(11);
        $unchanged = $this->createCityGrant(12, ['grant_amount' => 60]);

        $this->actingAs($this->createAdmin())
            ->post(route('admin.grants.city.bulk-update'), [
                'grant_ids' => [$changed->id, $unchanged->id],
                'fields' => ['grant_amount'],
                'grant_amount' => 60,
            ])
            ->assertSessionHas('alert-message', '1 city grant updated.');

        $auditLog = AuditLog::query()->where('action', 'city_grant_updated')->sole();
        $this->assertSame((string) $changed->id, (string) $auditLog->subject_id);
        $this->assertEquals(['grant_amount' => ['from' => 100, 'to' => 60]], $auditLog->context['changes']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('invalidBulkUpdateProvider')]
    public function test_invalid_bulk_updates_change_nothing(array $overrides, string $errorKey): void
    {
        $grant = $this->createCityGrant(11);

        $this->actingAs($this->createAdmin())
            ->from(route('admin.grants.city'))
            ->post(route('admin.grants.city.bulk-update'), [
                'grant_ids' => [$grant->id],
                'fields' => ['grant_amount'],
                'grant_amount' => 60,
                ...$overrides,
            ])
            ->assertRedirect(route('admin.grants.city'))
            ->assertSessionHasErrors($errorKey);

        $this->assertSame(100, $grant->fresh()->grant_amount);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidBulkUpdateProvider(): array
    {
        return [
            'no grants selected' => [['grant_ids' => []], 'grant_ids'],
            'unknown grant' => [['grant_ids' => [999999]], 'grant_ids.0'],
            'no fields chosen' => [['fields' => []], 'fields'],
            'city number is not bulk editable' => [['fields' => ['city_number']], 'fields.0'],
            'nested field name' => [['fields' => [['grant_amount']]], 'fields.0'],
            'chosen field without a value' => [['grant_amount' => ''], 'grant_amount'],
        ];
    }

    public function test_bulk_actions_require_the_manage_permission(): void
    {
        $grant = $this->createCityGrant(11);
        $viewer = $this->createAdmin(['view-city-grants']);

        $this->actingAs($viewer)
            ->post(route('admin.grants.city.create-range'), $this->rangePayload())
            ->assertForbidden();
        $this->actingAs($viewer)
            ->post(route('admin.grants.city.bulk-update'), [
                'grant_ids' => [$grant->id],
                'fields' => ['grant_amount'],
                'grant_amount' => 60,
            ])
            ->assertForbidden();
        $this->actingAs($viewer)
            ->get(route('admin.grants.city'))
            ->assertOk()
            ->assertDontSee('aria-label="Select city 11"', false)
            ->assertDontSee('Create range');

        $this->assertDatabaseCount('city_grants', 1);
        $this->assertSame(100, $grant->fresh()->grant_amount);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function createAdmin(array $permissions = ['view-city-grants', 'manage-city-grants']): User
    {
        $admin = $this->createVerifiedAdmin(['nation_id' => 930201]);
        $this->attachDiscordAccount($admin, ['discord_id' => '1930201']);

        return $this->grantPermissions($admin, $permissions);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createCityGrant(int $cityNumber, array $attributes = []): CityGrant
    {
        return CityGrant::query()->create([
            'city_number' => $cityNumber,
            'grant_amount' => 100,
            'enabled' => true,
            'description' => '',
            'requirements' => null,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function rangePayload(array $overrides = []): array
    {
        return [
            'city_from' => 11,
            'city_to' => 14,
            'grant_amount' => 75,
            'enabled' => '1',
            'description' => 'Growth support',
            'requirements_json' => json_encode(self::REQUIREMENTS, JSON_THROW_ON_ERROR),
            ...$overrides,
        ];
    }
}
