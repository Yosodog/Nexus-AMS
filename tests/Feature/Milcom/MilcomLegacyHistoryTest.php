<?php

namespace Tests\Feature\Milcom;

use App\Models\Nation;
use App\Models\WarCounter;
use App\Models\WarPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Milcom\Concerns\BuildsMilcomFixtures;
use Tests\TestCase;

class MilcomLegacyHistoryTest extends TestCase
{
    use BuildsMilcomFixtures;
    use RefreshDatabase;

    #[DataProvider('legacyLinks')]
    public function test_old_links_redirect_to_the_archive(string $path, string $legacyType): void
    {
        $this->actingAs($this->createMilcomManager());

        $this->get($path)
            ->assertRedirect(route('admin.milcom.archive', [
                'tab' => 'legacy',
                'legacy_type' => $legacyType,
            ]));

        $this->get(route('admin.milcom.archive', ['tab' => 'legacy', 'legacy_type' => $legacyType]))
            ->assertOk();
    }

    /** @return array<string, array{string, string}> */
    public static function legacyLinks(): array
    {
        return [
            'war room' => ['/admin/war-room', 'plans'],
            'plan' => ['/admin/war-plans/12', 'plans'],
            'plan export' => ['/admin/war-plans/12/targets/export-csv', 'plans'],
            'counter' => ['/admin/war-counters/77', 'counters'],
        ];
    }

    public function test_old_links_do_not_open_the_archive_to_admins_without_milcom_access(): void
    {
        $admin = $this->grantPermissions($this->createVerifiedAdmin(), ['view-wars']);
        $this->attachDiscordAccount($admin);

        $this->actingAs($admin)
            ->followingRedirects()
            ->get('/admin/war-counters/77')
            ->assertForbidden();
    }

    public function test_legacy_changes_are_no_longer_possible(): void
    {
        $plan = WarPlan::query()->create(['name' => 'Legacy Iron Tempest', 'status' => 'archived']);
        $this->actingAs($this->createMilcomManager());

        $this->postJson("/admin/war-plans/{$plan->id}/activate")->assertMethodNotAllowed();
        $this->postJson('/admin/war-counters')->assertNotFound();

        $this->assertSame('archived', $plan->fresh()->status);
    }

    public function test_legacy_plan_and_counter_details_remain_readable_through_v2_history_api(): void
    {
        $aggressor = Nation::factory()->create();
        $plan = WarPlan::query()->create([
            'name' => 'Legacy Coalition Dawn',
            'status' => 'archived',
            'archived_at' => now()->subDay(),
        ]);
        $counter = WarCounter::query()->create([
            'aggressor_nation_id' => $aggressor->id,
            'status' => 'archived',
            'team_size' => 3,
            'war_declaration_type' => 'ordinary',
            'discord_channel_id' => '423456789012345678',
            'archived_at' => now(),
        ]);
        $this->authenticateMilcomManager();

        $this->getJson("/api/v1/milcom/archive/legacy/plans/{$plan->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $plan->id)
            ->assertJsonPath('data.name', 'Legacy Coalition Dawn')
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.summary', 'Read-only legacy mass-war plan.');

        $this->getJson("/api/v1/milcom/archive/legacy/counters/{$counter->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $counter->id)
            ->assertJsonPath('data.aggressor.id', $aggressor->id)
            ->assertJsonPath('data.status', 'archived')
            ->assertJsonPath('data.discord_channel_id', '423456789012345678')
            ->assertJsonPath('data.summary', 'Read-only legacy fast counter.');
    }
}
