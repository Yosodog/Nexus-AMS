<?php

namespace Tests\Feature\Milcom;

use App\Livewire\Admin\AppSidebar;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Milcom\Concerns\BuildsMilcomFixtures;
use Tests\TestCase;

class MilcomInformationBoundaryTest extends TestCase
{
    use BuildsMilcomFixtures;
    use RefreshDatabase;

    public function test_war_viewer_cannot_open_or_export_operational_plans(): void
    {
        $operation = $this->createMilcomOperation(['name' => 'Restricted Operation']);
        $this->actingAs($this->createWarViewer());

        $this->get(route('admin.wars'))->assertOk();

        foreach ([
            route('admin.milcom.dashboard'),
            route('admin.milcom.plans'),
            route('admin.milcom.plans.show', $operation),
            route('admin.milcom.plans.export', $operation),
            route('admin.milcom.archive'),
        ] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_milcom_manager_can_open_and_export_operational_plans(): void
    {
        $operation = $this->createMilcomOperation(['name' => 'Authorized Operation']);
        $this->actingAs($this->createMilcomManager());

        $this->get(route('admin.milcom.plans'))->assertOk()->assertSee('Authorized Operation');
        $this->get(route('admin.milcom.plans.show', $operation))->assertOk()->assertSee('Authorized Operation');
        $this->get(route('admin.milcom.plans.export', $operation))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_milcom_navigation_requires_management_permission(): void
    {
        $this->actingAs($this->createWarViewer());
        Livewire::test(AppSidebar::class)->assertSee('Wars')->assertDontSee('Milcom');

        $this->actingAs($this->createMilcomManager());
        Livewire::test(AppSidebar::class)->assertSee('Milcom');
    }

    private function createWarViewer(): User
    {
        $viewer = $this->createVerifiedAdmin();
        $this->attachDiscordAccount($viewer);

        return $this->grantPermissions($viewer, ['view-wars']);
    }
}
