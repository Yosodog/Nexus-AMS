<?php

namespace Tests\Feature;

use App\Models\MMRTier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsTestUsers;
use Tests\TestCase;

class MMRBulkUpdateTest extends TestCase
{
    use BuildsTestUsers;
    use RefreshDatabase;

    public function test_bulk_update_validates_and_updates_tier_records(): void
    {
        $admin = $this->createAdmin();
        $tier = $this->createTier();

        $this->actingAs($admin)
            ->post(route('admin.mmr.updateAll'), [
                'tiers' => [
                    $tier->id => [
                        'money' => 5000,
                        'steel' => 25,
                    ],
                ],
            ])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-type', 'success');

        $tier->refresh();

        $this->assertSame(5000, $tier->money);
        $this->assertSame(25, $tier->steel);
        $this->assertSame(0, $tier->spies);
    }

    public function test_unknown_tier_ids_reject_the_entire_bulk_update(): void
    {
        $admin = $this->createAdmin();
        $tier = $this->createTier();

        $this->actingAs($admin)
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.updateAll'), [
                'tiers' => [
                    $tier->id => ['money' => 5000],
                    999999 => ['money' => 9000],
                ],
            ])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors('tiers.999999');

        $this->assertSame(0, $tier->fresh()->money);
    }

    public function test_non_array_tier_records_are_rejected(): void
    {
        $admin = $this->createAdmin();
        $tier = $this->createTier();

        $this->actingAs($admin)
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.updateAll'), [
                'tiers' => [$tier->id => 'invalid'],
            ])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors("tiers.{$tier->id}");

        $this->assertSame(0, $tier->fresh()->money);
    }

    public function test_unused_per_tier_update_route_is_not_registered(): void
    {
        $this->assertFalse(Route::has('admin.mmr.update'));
    }

    public function test_range_creates_missing_tiers_and_skips_existing_ones(): void
    {
        $existing = $this->createTier();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.mmr.store-range'), [
                'city_from' => 4,
                'city_to' => 7,
                'values' => ['steel' => 250, 'barracks' => 5, 'money' => ''],
            ])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-type', 'success')
            ->assertSessionHas('alert-message', '3 tiers created. Skipped city counts that already have one: 5.');

        $this->assertSame([4, 5, 6, 7], MMRTier::query()->orderBy('city_count')->pluck('city_count')->all());
        $this->assertSame(0, $existing->fresh()->steel);

        $created = MMRTier::query()->where('city_count', 6)->sole();
        $this->assertSame(250, $created->steel);
        $this->assertSame(5, $created->barracks);
        $this->assertSame(0, $created->money);
        $this->assertSame(0, $created->spies);
        $this->assertDatabaseHas('audit_logs', ['action' => 'mmr_tiers_created']);
    }

    public function test_range_reports_when_every_tier_already_exists(): void
    {
        $this->createTier();

        $this->actingAs($this->createAdmin())
            ->post(route('admin.mmr.store-range'), ['city_from' => 5, 'city_to' => 5])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHas('alert-type', 'error');

        $this->assertDatabaseCount('mmr_tiers', 1);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[DataProvider('invalidRangeProvider')]
    public function test_invalid_tier_ranges_create_nothing(array $payload, string $errorKey): void
    {
        $this->actingAs($this->createAdmin())
            ->from(route('admin.mmr.index'))
            ->post(route('admin.mmr.store-range'), ['city_from' => 4, 'city_to' => 7, ...$payload])
            ->assertRedirect(route('admin.mmr.index'))
            ->assertSessionHasErrors($errorKey);

        $this->assertDatabaseCount('mmr_tiers', 0);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidRangeProvider(): array
    {
        return [
            'reversed range' => [['city_from' => 8], 'city_to'],
            'fallback tier' => [['city_from' => 0], 'city_from'],
            'more than 100 tiers' => [['city_from' => 1, 'city_to' => 101], 'city_to'],
            'city count above column limit' => [['city_from' => 250, 'city_to' => 256], 'city_to'],
            'building count above column limit' => [['values' => ['barracks' => 256]], 'values.barracks'],
            'negative value' => [['values' => ['steel' => -1]], 'values.steel'],
            'unknown value' => [['values' => ['credits' => 1]], 'values'],
        ];
    }

    public function test_range_requires_the_manage_permission(): void
    {
        $viewer = $this->createVerifiedAdmin(['nation_id' => 930102]);
        $this->attachDiscordAccount($viewer, ['discord_id' => '1930102']);
        $this->grantPermissions($viewer, ['view-mmr']);

        $this->actingAs($viewer)
            ->post(route('admin.mmr.store-range'), ['city_from' => 4, 'city_to' => 7])
            ->assertForbidden();

        $this->assertDatabaseCount('mmr_tiers', 0);
    }

    private function createAdmin(): User
    {
        $admin = $this->createVerifiedAdmin(['nation_id' => 930101]);
        $this->attachDiscordAccount($admin, ['discord_id' => '1930101']);

        return $this->grantPermissions($admin, ['manage-mmr']);
    }

    private function createTier(): MMRTier
    {
        return MMRTier::query()->create([
            'city_count' => 5,
            'money' => 0,
            'steel' => 0,
            'aluminum' => 0,
            'munitions' => 0,
            'uranium' => 0,
            'food' => 0,
            'gasoline' => 0,
            'barracks' => 0,
            'factories' => 0,
            'hangars' => 0,
            'drydocks' => 0,
            'missiles' => 0,
            'nukes' => 0,
            'spies' => 0,
        ]);
    }
}
