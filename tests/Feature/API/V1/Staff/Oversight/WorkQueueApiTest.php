<?php

namespace Tests\Feature\API\V1\Staff\Oversight;

use App\Models\User;
use App\Services\StaffWorkQueue\StaffWorkItem;
use App\Services\StaffWorkQueue\StaffWorkQueueRegistry;
use App\Services\StaffWorkQueue\StaffWorkQueueSource;
use App\Support\Api\Docs\ApiDocRegistry;
use DateTimeInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class WorkQueueApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const READ = ['staff-oversight:read'];

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('pending_requests.cache_key', 'testing.api.staff-work-queue');
        config()->set('pending_requests.projection_cache_key', 'testing.api.staff-work-queue.projection');
        Cache::flush();
    }

    public function test_the_queue_only_shows_work_the_caller_may_see(): void
    {
        $createdAt = now()->subHours(4)->startOfSecond();
        $dueAt = now()->addDays(2)->startOfSecond();
        $this->bindSources([
            new ApiTestWorkQueueSource('loans', 'Loans', 'view-loans', [
                $this->item('loans', 11, 'Visible loan', $createdAt, 'https://nexus.test/admin/loans/11', dueAt: $dueAt, ownerKey: 'nation:77', ownerLabel: 'Beta Leader'),
            ]),
            new ApiTestWorkQueueSource('applications', 'Applications', 'view-applications', [
                $this->item('applications', 21, 'Classified applicant', now()->subHours(3), 'https://nexus.test/admin/applications/21'),
            ]),
        ]);
        $loanOfficer = $this->admin(['view-loans']);

        $this->withApiToken($loanOfficer, self::READ)
            ->getJson('/api/v1/admin/work-queue')
            ->assertOk()
            ->assertJsonPath('data', [[
                'key' => 'loans:11',
                'type' => 'loans',
                'type_label' => 'Loans',
                'id' => 11,
                'subject' => 'Visible loan',
                'status' => ['label' => 'Pending review', 'intent' => 'pending'],
                'urgency' => 'routine',
                'due_at' => $dueAt->toIso8601String(),
                'overdue' => false,
                'owner' => ['key' => 'nation:77', 'label' => 'Beta Leader'],
                'created_at' => $createdAt->toIso8601String(),
                'next_action_label' => 'Review item',
                'url' => 'https://nexus.test/admin/loans/11',
            ]])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.unfiltered_total', 1)
            ->assertJsonPath('meta.types', [['type' => 'loans', 'label' => 'Loans', 'count' => 1, 'available' => true]])
            ->assertJsonPath('meta.owners', [
                ['key' => 'unassigned', 'label' => 'Unassigned'],
                ['key' => 'nation:77', 'label' => 'Beta Leader'],
            ])
            ->assertJsonStructure(['meta' => ['generated_at', 'current_page', 'per_page', 'last_page'], 'links'])
            ->assertDontSee('Classified applicant')
            ->assertDontSee('applications');
    }

    public function test_the_queue_needs_the_scope_an_administrator_and_a_permission_for_some_kind_of_work(): void
    {
        $this->bindSources([
            new ApiTestWorkQueueSource('loans', 'Loans', 'view-loans', []),
        ]);
        $loanOfficer = $this->admin(['view-loans']);

        $this->withApiToken($loanOfficer, ['staff-finance:read'])
            ->getJson('/api/v1/admin/work-queue')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'staff-oversight:read');

        $this->withApiToken($this->createVerifiedUser(), self::READ)->getJson('/api/v1/admin/work-queue')->assertForbidden();
        $this->withApiToken($this->createVerifiedAdmin(), self::READ)->getJson('/api/v1/admin/work-queue')->assertForbidden();
        $this->withApiToken($this->admin(['view-audits']), self::READ)->getJson('/api/v1/admin/work-queue')->assertForbidden();

        // Holding a permission the route accepts is not enough when no registered kind of work uses it.
        $this->withApiToken($this->admin(['view-grants']), self::READ)->getJson('/api/v1/admin/work-queue')->assertForbidden();

        $this->withApiToken($loanOfficer, self::READ)
            ->getJson('/api/v1/admin/work-queue')
            ->assertOk()
            ->assertJsonPath('data', [])
            ->assertJsonPath('meta.total', 0);
    }

    public function test_federation_work_stays_on_the_website(): void
    {
        $this->bindSources([
            new ApiTestWorkQueueSource('loans', 'Loans', 'view-loans', [
                $this->item('loans', 1, 'Loan to review', now()->subHour(), 'https://nexus.test/admin/loans/1'),
            ]),
            new ApiTestWorkQueueSource('federation_link_approvals', 'Federation link approvals', 'manage-federation', [
                $this->item('federation_link_approvals', 5, 'Link request from a partner', now()->subHour(), 'https://nexus.test/admin/federation'),
            ]),
        ]);
        $federationOnly = $this->admin(['manage-federation']);
        $both = $this->admin(['view-loans', 'manage-federation']);

        $this->withApiToken($federationOnly, self::READ)->getJson('/api/v1/admin/work-queue')->assertForbidden();

        $this->withApiToken($both, self::READ)
            ->getJson('/api/v1/admin/work-queue')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.key', 'loans:1')
            ->assertJsonPath('meta.unfiltered_total', 1)
            ->assertJsonCount(1, 'meta.types')
            ->assertDontSee('federation');

        $this->withApiToken($both, self::READ)
            ->getJson('/api/v1/admin/work-queue?type=federation_link_approvals')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('type');
    }

    public function test_the_filters_match_the_admin_work_queue(): void
    {
        $this->bindSources([
            new ApiTestWorkQueueSource('loans', 'Loans', 'view-loans', [
                $this->item('loans', 1, 'Old Alpha loan', now()->subDays(5), 'https://nexus.test/admin/loans/1'),
                $this->item('loans', 2, 'Recent Beta loan', now()->subHours(2), 'https://nexus.test/admin/loans/2', ownerKey: 'nation:77', ownerLabel: 'Beta Leader'),
            ]),
            new ApiTestWorkQueueSource('grants', 'Grants', 'view-grants', [
                $this->item('grants', 3, 'Grant for Gamma', now()->subHours(1), 'https://nexus.test/admin/grants/3'),
            ]),
        ]);
        $token = $this->createApiToken($this->admin(['view-loans', 'view-grants']), self::READ);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/admin/work-queue?q=Beta&type=loans&urgency=routine&owner=nation:77&sort=age&direction=asc')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'Recent Beta loan')
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.unfiltered_total', 3);

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/admin/work-queue?sort=age&direction=desc')
            ->assertOk()
            ->assertJsonPath('data.0.subject', 'Old Alpha loan')
            ->assertJsonPath('data.0.urgency', 'urgent')
            ->assertJsonPath('data.2.subject', 'Grant for Gamma');

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/admin/work-queue?owner=unassigned&type=loans')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'Old Alpha loan')
            ->assertJsonPath('data.0.owner', null);

        $paged = $this->withPlainApiToken($token)
            ->getJson('/api/v1/admin/work-queue?sort=age&direction=desc&per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.subject', 'Grant for Gamma')
            ->assertJsonPath('meta.per_page', 2)
            ->assertJsonPath('meta.last_page', 2);
        $this->assertStringContainsString('/api/v1/admin/work-queue?', (string) $paged->json('links.prev'));

        $this->withPlainApiToken($token)
            ->getJson('/api/v1/admin/work-queue?type=applications&urgency=soon&sort=name')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'urgency', 'sort']);
    }

    public function test_a_kind_of_work_that_fails_to_load_is_reported_without_hiding_the_rest(): void
    {
        $this->bindSources([
            new ApiTestWorkQueueSource('loans', 'Loans', 'view-loans', [
                $this->item('loans', 5, 'Healthy loan item', now()->subHour(), 'https://nexus.test/admin/loans/5'),
            ]),
            new ApiTestWorkQueueSource('applications', 'Applications', 'view-applications', [], fail: true),
        ]);

        $this->withApiToken($this->admin(['view-loans', 'view-applications']), self::READ)
            ->getJson('/api/v1/admin/work-queue')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.types', [
                ['type' => 'loans', 'label' => 'Loans', 'count' => 1, 'available' => true],
                ['type' => 'applications', 'label' => 'Applications', 'count' => null, 'available' => false],
            ]);
    }

    public function test_the_route_accepts_exactly_the_permissions_the_registered_work_sources_use(): void
    {
        $registry = app(ApiDocRegistry::class);
        $route = $registry->publicRoutes()['api.v1.staff.work-queue.index'];

        $expected = collect(app(StaffWorkQueueRegistry::class)->viewAbilitiesByType())
            ->reject(fn (array $abilities, string $type): bool => str_starts_with($type, 'federation_'))
            ->flatten()
            ->unique()
            ->sort()
            ->values()
            ->all();

        $this->assertSame($expected, collect($registry->permissionsFor($route))->sort()->values()->all());
    }

    public function test_the_work_queue_route_is_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.staff.work-queue.');
    }

    /**
     * @param  list<StaffWorkQueueSource>  $sources
     */
    private function bindSources(array $sources): void
    {
        $this->app->instance(StaffWorkQueueRegistry::class, new StaffWorkQueueRegistry($sources));
    }

    private function item(
        string $type,
        int $id,
        string $subject,
        DateTimeInterface $createdAt,
        string $url,
        ?DateTimeInterface $dueAt = null,
        ?string $ownerKey = null,
        ?string $ownerLabel = null,
    ): StaffWorkItem {
        return new StaffWorkItem(
            type: $type,
            id: $id,
            typeLabel: str($type)->headline()->toString(),
            subject: $subject,
            createdAt: $createdAt,
            ownerKey: $ownerKey,
            ownerLabel: $ownerLabel,
            statusLabel: 'Pending review',
            statusIntent: 'pending',
            statusIcon: 'clock',
            nextActionLabel: 'Review item',
            url: $url,
            dueAt: $dueAt,
            searchTerms: ['internal-reference-'.$id],
            safeFacts: ['amount' => 5000],
        );
    }

    /**
     * @param  list<string>  $permissions
     */
    private function admin(array $permissions): User
    {
        return $this->grantPermissions($this->createVerifiedAdmin(), $permissions);
    }
}

final class ApiTestWorkQueueSource implements StaffWorkQueueSource
{
    /**
     * @param  list<StaffWorkItem>  $items
     */
    public function __construct(
        private readonly string $type,
        private readonly string $label,
        private readonly string $ability,
        private readonly array $items,
        private readonly bool $fail = false,
    ) {}

    public function type(): string
    {
        return $this->type;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function ability(): string
    {
        return $this->ability;
    }

    public function load(): array
    {
        if ($this->fail) {
            throw new RuntimeException('Simulated queue source failure.');
        }

        return $this->items;
    }
}
