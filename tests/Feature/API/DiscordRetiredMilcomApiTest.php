<?php

namespace Tests\Feature\API;

use App\Models\DiscordAccount;
use App\Models\Nation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\SignsDiscordInteractions;
use Tests\TestCase;

class DiscordRetiredMilcomApiTest extends TestCase
{
    use RefreshDatabase;
    use SignsDiscordInteractions;

    private const BOT_KEY = 'retired-milcom-test-key';

    private const GUILD_ID = '123456789012345678';

    private const DISCORD_ID = '234567890123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configureDiscordInteractionSigning();

        config([
            'services.discord_bot_key' => self::BOT_KEY,
            'services.discord.guild_id' => self::GUILD_ID,
        ]);
    }

    #[DataProvider('retiredEndpoints')]
    public function test_retired_endpoints_tell_an_older_bot_the_action_is_gone(string $method, string $path): void
    {
        $user = User::factory()->verified()->create(['nation_id' => Nation::factory()->create()->id]);
        DiscordAccount::factory()->create([
            'user_id' => $user->id,
            'discord_id' => self::DISCORD_ID,
            'unlinked_at' => null,
        ]);

        $this->withHeaders($this->signedDiscordInteractionHeaders(
            self::BOT_KEY,
            self::GUILD_ID,
            self::DISCORD_ID,
            '345678901234567890',
            'war',
        ))
            ->json($method, $path)
            ->assertGone()
            ->assertJsonPath('error.code', 'legacy_milcom_gone')
            ->assertJsonPath('meta.contract_version', 1)
            ->assertJsonStructure(['message', 'error' => ['code', 'message']]);
    }

    /** @return array<string, array{string, string}> */
    public static function retiredEndpoints(): array
    {
        return [
            'show counter' => ['GET', '/api/v1/discord/war-counters/77'],
            'attach channel' => ['POST', '/api/v1/discord/war-counters/attach-channel'],
            'archive counter' => ['POST', '/api/v1/discord/war-counters/archive'],
            'list assignments' => ['GET', '/api/v1/discord/me/war-assignments'],
            'respond to assignment' => ['POST', '/api/v1/discord/me/war-assignments/plan/7/response'],
        ];
    }

    public function test_retired_endpoints_still_require_the_bot_key(): void
    {
        $this->getJson('/api/v1/discord/war-counters/77')->assertUnauthorized();
    }
}
