<?php

namespace Tests\Feature\API\V1\Member;

use App\Models\Account;
use App\Models\Alliance;
use App\Models\Nation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsApiContract;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class DirectoryApiTest extends FeatureTestCase
{
    use AssertsApiContract;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const NATION_KEYS = [
        'id',
        'nation_name',
        'leader_name',
        'alliance',
        'alliance_position',
        'continent',
        'color',
        'num_cities',
        'score',
        'vacation_mode_turns',
        'beige_turns',
        'flag',
        'game_url',
        'synced_at',
    ];

    private const ALLIANCE_KEYS = [
        'id',
        'name',
        'acronym',
        'rank',
        'score',
        'average_score',
        'color',
        'accepting_members',
        'synced_nation_count',
        'flag',
        'game_url',
        'synced_at',
    ];

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->token = $this->createApiToken($this->createVerifiedUser(), ['directory:read']);
    }

    public function test_a_nation_lookup_returns_only_public_game_facts(): void
    {
        $alliance = Alliance::factory()->create(['name' => 'Rose', 'acronym' => 'RSE']);
        $nation = Nation::factory()->create([
            'alliance_id' => $alliance->id,
            'nation_name' => 'Arrakis',
            'leader_name' => 'Paul',
            'num_cities' => 21,
            'score' => 3541.25,
            'color' => 'green',
            'beige_turns' => 3,
            'discord' => 'paul#0001',
            'discord_id' => '123456789012345678',
        ]);
        $account = new Account;
        $account->nation_id = $nation->id;
        $account->name = 'Spice vault';
        $account->money = 987654321;
        $account->save();
        $this->createVerifiedUser(['nation_id' => $nation->id, 'email' => 'paul@example.test']);

        $response = $this->withPlainApiToken($this->token)
            ->getJson("/api/v1/nations/{$nation->id}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $nation->id,
                'nation_name' => 'Arrakis',
                'leader_name' => 'Paul',
                'alliance' => ['id' => $alliance->id, 'name' => 'Rose', 'acronym' => 'RSE'],
                'alliance_position' => 'MEMBER',
                'continent' => 'NA',
                'color' => 'green',
                'num_cities' => 21,
                'score' => 3541.25,
                'vacation_mode_turns' => 0,
                'beige_turns' => 3,
                'flag' => $nation->flag,
                'game_url' => 'https://politicsandwar.com/nation/id='.$nation->id,
                'synced_at' => $nation->fresh()->updated_at->toIso8601String(),
            ]]);

        $this->assertSame(self::NATION_KEYS, array_keys($response->json('data')));

        foreach (['paul#0001', '123456789012345678', 'paul@example.test', 'Spice vault', '987654321', 'espionage', 'spies', 'project_bits'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_nations_can_be_searched_filtered_and_paged(): void
    {
        $rose = Alliance::factory()->create();
        $other = Alliance::factory()->create();
        $exact = Nation::factory()->create(['alliance_id' => $rose->id, 'nation_name' => 'Caladan', 'leader_name' => 'Leto']);
        $partial = Nation::factory()->create(['alliance_id' => $rose->id, 'nation_name' => 'New Caladan', 'leader_name' => 'Jessica']);
        $byLeader = Nation::factory()->create(['alliance_id' => $other->id, 'nation_name' => 'Giedi Prime', 'leader_name' => 'Caladan Hater']);
        Nation::factory()->create(['alliance_id' => $other->id, 'nation_name' => 'Ix', 'leader_name' => 'Vernius']);
        Nation::factory()->create(['alliance_id' => $rose->id, 'nation_name' => 'Deleted Caladan'])->delete();

        $response = $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?query=Caladan')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $exact->id)
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.per_page', 25)
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);

        $this->assertSame(self::NATION_KEYS, array_keys($response->json('data.0')));
        $this->assertEqualsCanonicalizing(
            [$exact->id, $partial->id, $byLeader->id],
            array_column($response->json('data'), 'id'),
        );

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?query=Caladan&alliance_id='.$rose->id)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['id' => $byLeader->id]);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?query='.$partial->id)
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $partial->id);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?alliance_id='.$other->id.'&per_page=1&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nation_name', 'Ix')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.current_page', 2);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?per_page=5000')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 4);
    }

    public function test_search_text_is_bound_and_never_runs_as_sql(): void
    {
        Nation::factory()->create(['nation_name' => 'Percent Land', 'leader_name' => 'Nobody']);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?query='.urlencode("' OR 1=1 --"))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alliances?query='.urlencode("') OR ('1'='1"))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->assertDatabaseCount('nations', 1);
    }

    public function test_directory_searches_validate_their_input(): void
    {
        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?query='.str_repeat('a', 65))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('query');

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/nations?alliance_id=rose')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('alliance_id');

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alliances?query='.urlencode("bad\x07bell"))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('query');
    }

    public function test_an_alliance_lookup_and_search_return_only_public_game_facts(): void
    {
        $rose = Alliance::factory()->create(['name' => 'Rose', 'acronym' => 'RSE', 'rank' => 3, 'score' => 250000.5, 'average_score' => 4100.25, 'color' => 'pink']);
        $roseBuds = Alliance::factory()->create(['name' => 'Rose Buds', 'acronym' => 'BUD', 'rank' => 40]);
        Alliance::factory()->create(['name' => 'Eclipse', 'acronym' => 'ECL', 'rank' => 1]);
        Nation::factory()->count(2)->create(['alliance_id' => $rose->id]);

        $response = $this->withPlainApiToken($this->token)
            ->getJson("/api/v1/alliances/{$rose->id}")
            ->assertOk()
            ->assertExactJson(['data' => [
                'id' => $rose->id,
                'name' => 'Rose',
                'acronym' => 'RSE',
                'rank' => 3,
                'score' => 250000.5,
                'average_score' => 4100.25,
                'color' => 'pink',
                'accepting_members' => true,
                'synced_nation_count' => 2,
                'flag' => $rose->flag,
                'game_url' => 'https://politicsandwar.com/alliance/id='.$rose->id,
                'synced_at' => $rose->fresh()->updated_at->toIso8601String(),
            ]]);

        $this->assertSame(self::ALLIANCE_KEYS, array_keys($response->json('data')));
        $this->assertStringNotContainsString('discord_link', $response->getContent());

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alliances?query=rose')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $rose->id)
            ->assertJsonPath('data.1.id', $roseBuds->id)
            ->assertJsonPath('meta.total', 2);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alliances?query=BUD')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $roseBuds->id);

        $this->withPlainApiToken($this->token)
            ->getJson('/api/v1/alliances?per_page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'Eclipse')
            ->assertJsonPath('meta.total', 3);
    }

    public function test_unknown_or_deleted_records_are_not_found(): void
    {
        $deleted = Nation::factory()->create();
        $deleted->delete();

        $this->withPlainApiToken($this->token)->getJson('/api/v1/nations/999999999')->assertNotFound();
        $this->withPlainApiToken($this->token)->getJson("/api/v1/nations/{$deleted->id}")->assertNotFound();
        $this->withPlainApiToken($this->token)->getJson('/api/v1/alliances/999999999')->assertNotFound();
        $this->withPlainApiToken($this->token)->getJson('/api/v1/nations/abc')->assertNotFound();
        $this->withPlainApiToken($this->token)->getJson('/api/v1/alliances/abc')->assertNotFound();
    }

    public function test_the_directory_needs_its_scope_and_does_not_shadow_older_nation_routes(): void
    {
        $user = $this->createVerifiedUser();
        $nation = Nation::factory()->create();
        $alliance = Alliance::factory()->create();

        foreach (['/api/v1/nations', "/api/v1/nations/{$nation->id}", '/api/v1/alliances', "/api/v1/alliances/{$alliance->id}"] as $path) {
            $this->withApiToken($user, ['profile:read'])
                ->getJson($path)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'directory:read');
        }

        $this->assertSame(
            'api.v1.nations.profitability',
            app('router')->getRoutes()->match(request()->create("/api/v1/nations/{$nation->id}/profitability"))->getName(),
        );
        $this->assertSame(
            'api.v1.simulators.nation',
            app('router')->getRoutes()->match(request()->create("/api/v1/simulators/nations/{$nation->id}"))->getName(),
        );
        $this->assertSame(
            'api.v1.directory.nations.show',
            app('router')->getRoutes()->match(request()->create("/api/v1/nations/{$nation->id}"))->getName(),
        );
    }

    public function test_the_directory_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.directory.');
    }
}
