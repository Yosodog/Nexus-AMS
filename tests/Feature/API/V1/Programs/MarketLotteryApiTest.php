<?php

namespace Tests\Feature\API\V1\Programs;

use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Models\LotteryDrawing;
use App\Models\LotteryPurchase;
use App\Models\LotteryTicket;
use App\Models\MarketResource;
use App\Models\MarketTransaction;
use App\Models\TradePrice;
use App\Services\LotteryService;
use App\Services\PWHelperService;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;

class MarketLotteryApiTest extends ProgramApiTestCase
{
    public function test_the_market_shows_prices_caps_and_the_callers_recent_sales(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [$other, $otherNation, $otherAccount] = $this->createMember();
        $this->seedTradePrices(100);
        $this->createMarketResource('coal', adjustmentPercent: 10, cap: 500);
        $this->createMarketResource('oil', cap: 0);
        $this->createMarketResource('food', enabled: false);
        $sale = $this->createSale($user->id, $nation->id, $account->id);
        $this->createSale($other->id, $otherNation->id, $otherAccount->id);

        $response = $this->withApiToken($user, ['market:read'])
            ->getJson('/api/v1/market')
            ->assertOk()
            ->assertJsonCount(1, 'data.recent_sales')
            ->assertJsonPath('data.recent_sales.0.id', $sale->id)
            ->assertJsonPath('data.recent_sales.0.resource', 'coal')
            ->assertJsonPath('data.recent_sales.0.amount', 2.5)
            ->assertJsonPath('data.recent_sales.0.unit_price', 110)
            ->assertJsonPath('data.recent_sales.0.money_paid', 275)
            ->assertJsonPath('data.recent_sales.0.account_id', $account->id);

        $resources = collect($response->json('data.resources'))->keyBy('resource');

        $this->assertSame([
            'resource' => 'coal',
            'unit_price' => 110,
            'base_price' => 100,
            'adjustment_percent' => 10,
            'buy_cap_remaining' => 500,
            'sold_out' => false,
        ], $resources['coal']);
        $this->assertTrue($resources['oil']['sold_out']);
        $this->assertFalse($resources->has('food'));
        $this->assertSame([
            'id', 'resource', 'amount', 'unit_price', 'adjustment_percent', 'money_paid', 'account_id', 'sold_at',
        ], array_keys($response->json('data.recent_sales.0')));
    }

    public function test_the_market_is_closed_to_nations_outside_the_alliance(): void
    {
        [$outsider] = $this->createMember(['alliance_id' => 4242]);

        $this->withApiToken($outsider, ['market:read'])
            ->getJson('/api/v1/market')
            ->assertForbidden()
            ->assertJsonPath('code', 'forbidden');
    }

    public function test_a_member_can_sell_to_the_market(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 20, 'coal' => 10]);
        $this->seedTradePrices(100);
        $marketResource = $this->createMarketResource('coal', adjustmentPercent: 10, cap: 100);

        $this->withApiToken($user, ['market:write'])
            ->postJson('/api/v1/market/sales', [
                'account_id' => $account->id,
                'resource' => 'coal',
                'amount' => 2.5,
            ], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.resource', 'coal')
            ->assertJsonPath('data.amount', 2.5)
            ->assertJsonPath('data.unit_price', 110)
            ->assertJsonPath('data.adjustment_percent', 10)
            ->assertJsonPath('data.money_paid', 275)
            ->assertJsonPath('data.account_id', $account->id);

        $account->refresh();

        $this->assertEquals(295, $account->money);
        $this->assertEquals(7.5, $account->coal);
        $this->assertEquals(97.5, $marketResource->fresh()->buy_cap_remaining);
        $this->assertDatabaseHas('market_transactions', ['user_id' => $user->id, 'nation_id' => $nation->id, 'resource' => 'coal']);
    }

    public function test_a_retried_sale_with_the_same_key_is_paid_once(): void
    {
        [$user, , $account] = $this->createMember(accountAttributes: ['money' => 0, 'coal' => 10]);
        $this->seedTradePrices(100);
        $this->createMarketResource('coal', cap: 100);
        $token = $this->createApiToken($user, ['market:write']);
        $body = ['account_id' => $account->id, 'resource' => 'coal', 'amount' => 2];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/market/sales', $body)
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');

        $headers = $this->idempotencyHeader('market-sale-1');
        $this->withPlainApiToken($token)->postJson('/api/v1/market/sales', $body, $headers)->assertCreated();
        $this->withPlainApiToken($token)->postJson('/api/v1/market/sales', $body, $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, MarketTransaction::query()->count());
        $this->assertEquals(200, $account->fresh()->money);
        $this->assertEquals(8, $account->fresh()->coal);
    }

    public function test_sales_are_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['coal' => 10, 'oil' => 10, 'food' => 10]);
        [, , $otherAccount] = $this->createMember(accountAttributes: ['coal' => 10]);
        [$vacationer, , $vacationAccount] = $this->createMember(['vacation_mode_turns' => 12], ['coal' => 10]);
        [$applicant, , $applicantAccount] = $this->createMember(['alliance_position' => 'APPLICANT', 'alliance_position_id' => 1], ['coal' => 10]);
        $frozen = $this->createAccount($nation, ['name' => 'Frozen', 'coal' => 10, 'frozen' => true]);
        $this->seedTradePrices(100);
        $this->createMarketResource('coal', cap: 100);
        $this->createMarketResource('oil', cap: 1);
        $this->createMarketResource('food', enabled: false);
        $token = $this->createApiToken($user, ['market:write']);
        $sell = fn (array $body) => $this->withPlainApiToken($token)
            ->postJson('/api/v1/market/sales', $body, $this->idempotencyHeader())
            ->assertUnprocessable();

        $sell(['account_id' => $otherAccount->id, 'resource' => 'coal', 'amount' => 1])->assertJsonValidationErrors('account_id');
        $sell(['account_id' => $account->id, 'resource' => 'money', 'amount' => 1])->assertJsonValidationErrors('resource');
        $sell(['account_id' => $account->id, 'resource' => 'coal', 'amount' => 0.5])->assertJsonValidationErrors('amount');
        $sell(['account_id' => $account->id, 'resource' => 'coal', 'amount' => 1.001])->assertJsonValidationErrors('amount');
        $sell(['account_id' => $account->id, 'resource' => 'coal', 'amount' => 50])
            ->assertJsonValidationErrors(['amount' => 'Your account does not have enough of this resource.']);
        $sell(['account_id' => $account->id, 'resource' => 'oil', 'amount' => 5])
            ->assertJsonValidationErrors(['amount' => 'That sale exceeds the remaining buy cap for this resource.']);
        $sell(['account_id' => $account->id, 'resource' => 'food', 'amount' => 5])
            ->assertJsonValidationErrors(['resource' => 'That resource is not currently buyable.']);
        $sell(['account_id' => $frozen->id, 'resource' => 'coal', 'amount' => 1])
            ->assertJsonValidationErrors(['account' => 'This account is frozen. Sales are disabled.']);

        $this->withApiToken($vacationer, ['market:write'])
            ->postJson('/api/v1/market/sales', ['account_id' => $vacationAccount->id, 'resource' => 'coal', 'amount' => 1], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vacation_mode' => 'Your nation cannot sell while in vacation mode.']);

        $this->withApiToken($applicant, ['market:write'])
            ->postJson('/api/v1/market/sales', ['account_id' => $applicantAccount->id, 'resource' => 'coal', 'amount' => 1], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance' => 'Applicants are not eligible to sell on the market.']);

        $this->assertSame(0, MarketTransaction::query()->count());
        $this->assertDatabaseCount('manual_transactions', 0);
    }

    public function test_market_managers_cannot_sell_to_the_market_they_control(): void
    {
        [$user, , $account] = $this->createMember(accountAttributes: ['coal' => 10]);
        $this->seedTradePrices(100);
        $this->createMarketResource('coal', cap: 100);
        $manager = $this->grantPermissions($user, ['manage-market']);

        $this->withApiToken($manager, ['market:write'])
            ->postJson('/api/v1/market/sales', ['account_id' => $account->id, 'resource' => 'coal', 'amount' => 1], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account' => 'Market managers cannot sell resources to the market they control.']);

        $this->assertSame(0, MarketTransaction::query()->count());
    }

    public function test_the_lottery_overview_shows_the_open_drawing_limits_and_recent_results(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [$winner, $winnerNation, $winnerAccount] = $this->createMember(['leader_name' => 'Grace Hopper']);
        $past = LotteryDrawing::factory()->drawn()->create([
            'starts_at' => now()->subWeeks(2)->startOfWeek(),
            'ends_at' => now()->subWeek()->startOfWeek(),
            'ticket_count' => 4,
            'jackpot_amount' => 180000,
            'winning_code' => 'ABC',
        ]);
        $winningTicket = $this->createTicket($past, $winner->id, $winnerNation->id, $winnerAccount->id, 'ABC');
        $past->update(['winning_ticket_id' => $winningTicket->id]);
        $drawing = app(LotteryService::class)->currentDrawing();
        $this->createTicket($drawing, $user->id, $nation->id, $account->id, 'X1Z');
        $this->createTicket($drawing, $winner->id, $winnerNation->id, $winnerAccount->id, 'Q2Q');

        $response = $this->withApiToken($user, ['market:read'])
            ->getJson('/api/v1/lottery')
            ->assertOk()
            ->assertJsonPath('data.drawing.id', $drawing->id)
            ->assertJsonPath('data.drawing.status', 'open')
            ->assertJsonPath('data.drawing.sales_enabled', true)
            ->assertJsonPath('data.drawing.ticket_price', 50000)
            ->assertJsonPath('data.drawing.jackpot_percent', 90)
            ->assertJsonPath('data.drawing.total_codes', 46656)
            ->assertJsonPath('data.my_ticket_count', 1)
            ->assertJsonPath('data.nation_tickets_remaining', $drawing->max_tickets_per_nation - 1)
            ->assertJsonCount(1, 'data.recent_drawings')
            ->assertJsonPath('data.recent_drawings.0.id', $past->id)
            ->assertJsonPath('data.recent_drawings.0.winning_code', 'ABC')
            ->assertJsonPath('data.recent_drawings.0.winner', 'Grace Hopper')
            ->assertJsonPath('data.recent_drawings.0.jackpot_amount', 180000);

        $this->assertSame([
            'id', 'status', 'starts_at', 'ends_at', 'sales_enabled', 'ticket_price', 'jackpot_amount', 'rollover_amount',
            'jackpot_percent', 'jackpot_contribution_per_ticket', 'tickets_sold', 'tickets_remaining', 'total_codes',
            'max_tickets_per_purchase', 'max_tickets_per_nation',
        ], array_keys($response->json('data.drawing')));
        $this->assertStringNotContainsString('allocation_seed', $response->getContent());
        $this->assertStringNotContainsString($winner->email, $response->getContent());
    }

    public function test_the_ticket_list_shows_only_the_callers_tickets_in_the_open_drawing(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [$other, $otherNation, $otherAccount] = $this->createMember();
        $drawing = app(LotteryService::class)->currentDrawing();
        $ticket = $this->createTicket($drawing, $user->id, $nation->id, $account->id, 'X1Z');
        $this->createTicket($drawing, $other->id, $otherNation->id, $otherAccount->id, 'Q2Q');
        $old = LotteryDrawing::factory()->drawn()->create([
            'starts_at' => now()->subWeeks(2)->startOfWeek(),
            'ends_at' => now()->subWeek()->startOfWeek(),
        ]);
        $this->createTicket($old, $user->id, $nation->id, $account->id, 'OLD');

        $response = $this->withApiToken($user, ['market:read'])
            ->getJson('/api/v1/lottery/tickets')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $ticket->id)
            ->assertJsonPath('data.0.code', 'X1Z')
            ->assertJsonPath('data.0.drawing_id', $drawing->id)
            ->assertJsonPath('data.0.account.id', $account->id)
            ->assertJsonPath('data.0.price_paid', 50000)
            ->assertJsonPath('meta.drawing_id', $drawing->id)
            ->assertJsonPath('meta.total', 1);

        $this->assertSame([
            'id', 'drawing_id', 'code', 'price_paid', 'jackpot_contribution', 'account_id', 'account', 'purchased_at',
        ], array_keys($response->json('data.0')));
    }

    public function test_a_member_can_buy_lottery_tickets(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 500000]);

        $response = $this->withApiToken($user, ['market:write'])
            ->postJson('/api/v1/lottery/tickets', [
                'account_id' => $account->id,
                'quantity' => 2,
            ], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.quantity', 2)
            ->assertJsonPath('data.total_cost', 100000)
            ->assertJsonCount(2, 'data.tickets')
            ->assertJsonPath('data.tickets.0.account.id', $account->id)
            ->assertJsonPath('data.tickets.0.price_paid', 50000);

        $drawing = LotteryDrawing::query()->sole();

        $this->assertSame($drawing->id, $response->json('data.drawing_id'));
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{3}$/', $response->json('data.tickets.0.code'));
        $this->assertEquals(400000, $account->fresh()->money);
        $this->assertSame(2, LotteryTicket::query()->where('nation_id', $nation->id)->count());
        $this->assertSame(2, $drawing->ticket_count);
    }

    public function test_a_retried_ticket_purchase_is_charged_once_even_after_the_replay_cache_is_gone(): void
    {
        [$user, , $account] = $this->createMember(accountAttributes: ['money' => 500000]);
        $token = $this->createApiToken($user, ['market:write']);
        $body = ['account_id' => $account->id, 'quantity' => 2];
        $headers = $this->idempotencyHeader('lottery-purchase-1');

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/lottery/tickets', $body)
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');

        $first = $this->withPlainApiToken($token)->postJson('/api/v1/lottery/tickets', $body, $headers)->assertCreated();

        Cache::flush();
        Cache::forever('alliances:membership:ids', [self::ALLIANCE_ID]);

        $second = $this->withPlainApiToken($token)->postJson('/api/v1/lottery/tickets', $body, $headers)->assertCreated();

        $this->assertSame(
            collect($first->json('data.tickets'))->pluck('code')->sort()->values()->all(),
            collect($second->json('data.tickets'))->pluck('code')->sort()->values()->all(),
        );
        $this->assertSame(1, LotteryPurchase::query()->count());
        $this->assertSame(2, LotteryTicket::query()->count());
        $this->assertEquals(400000, $account->fresh()->money);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/lottery/tickets', ['account_id' => $account->id, 'quantity' => 3], $headers)
            ->assertUnprocessable();

        $this->assertSame(2, LotteryTicket::query()->count());
    }

    public function test_two_members_can_use_the_same_idempotency_key(): void
    {
        [$first, , $firstAccount] = $this->createMember(accountAttributes: ['money' => 500000]);
        [$second, , $secondAccount] = $this->createMember(accountAttributes: ['money' => 500000]);
        $headers = $this->idempotencyHeader('shared-key');

        $this->withApiToken($first, ['market:write'])
            ->postJson('/api/v1/lottery/tickets', ['account_id' => $firstAccount->id, 'quantity' => 1], $headers)
            ->assertCreated();
        $this->withApiToken($second, ['market:write'])
            ->postJson('/api/v1/lottery/tickets', ['account_id' => $secondAccount->id, 'quantity' => 1], $headers)
            ->assertCreated();

        $this->assertSame(2, LotteryPurchase::query()->count());
    }

    public function test_ticket_purchases_are_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 60000]);
        [, , $otherAccount] = $this->createMember(accountAttributes: ['money' => 500000]);
        $frozen = $this->createAccount($nation, ['name' => 'Frozen', 'money' => 500000, 'frozen' => true]);
        $token = $this->createApiToken($user, ['market:write']);
        $buy = fn (array $body) => $this->withPlainApiToken($token)
            ->postJson('/api/v1/lottery/tickets', $body, $this->idempotencyHeader());

        $buy(['account_id' => $otherAccount->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'Select one of your active accounts.']);
        $buy(['account_id' => $account->id, 'quantity' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity' => 'Purchase at least one ticket.']);
        $buy(['account_id' => $account->id, 'quantity' => 2])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'The selected account does not have enough money for this purchase.']);
        $buy(['account_id' => $frozen->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'Frozen accounts cannot be used to buy lottery tickets.');
        $buy(['account_id' => $account->id, 'quantity' => 1, 'drawing_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('drawing_id');

        LotteryDrawing::query()->update(['sales_enabled' => false]);

        $buy(['account_id' => $account->id, 'quantity' => 1])
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'Lottery ticket sales are currently paused.');

        $this->assertSame(0, LotteryTicket::query()->count());
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertEquals(60000, $account->fresh()->money);
    }

    public function test_a_closed_drawing_cannot_be_bought_into(): void
    {
        [$user, , $account] = $this->createMember(accountAttributes: ['money' => 500000]);
        $closed = LotteryDrawing::factory()->drawn()->create([
            'starts_at' => now()->subWeeks(2)->startOfWeek(),
            'ends_at' => now()->subWeek()->startOfWeek(),
        ]);

        $this->withApiToken($user, ['market:write'])
            ->postJson('/api/v1/lottery/tickets', [
                'account_id' => $account->id,
                'quantity' => 1,
                'drawing_id' => $closed->id,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This lottery drawing is closed. Please refresh for the new drawing.');

        $this->assertSame(0, LotteryTicket::query()->count());
    }

    public function test_applicants_cannot_see_or_play_the_lottery(): void
    {
        [$applicant, , $account] = $this->createMember(['alliance_position' => 'APPLICANT', 'alliance_position_id' => 1], ['money' => 500000]);

        $this->withApiToken($applicant, ['market:read'])->getJson('/api/v1/lottery')->assertForbidden();
        $this->withApiToken($applicant, ['market:read'])->getJson('/api/v1/lottery/tickets')->assertForbidden();
        $this->withApiToken($applicant, ['market:write'])
            ->postJson('/api/v1/lottery/tickets', ['account_id' => $account->id, 'quantity' => 1], $this->idempotencyHeader())
            ->assertForbidden();

        $this->assertSame(0, LotteryTicket::query()->count());
        $this->assertSame(0, LotteryDrawing::query()->count());
    }

    public function test_market_and_lottery_endpoints_need_their_scopes(): void
    {
        [$user, , $account] = $this->createMember(accountAttributes: ['money' => 500000, 'coal' => 10]);

        foreach (['/api/v1/market', '/api/v1/lottery', '/api/v1/lottery/tickets', '/api/v1/trade-prices/average-24h'] as $uri) {
            $this->withApiToken($user, ['grants:read'])
                ->getJson($uri)
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'market:read');
        }

        $readOnly = $this->createApiToken($user, ['market:read']);

        $this->withPlainApiToken($readOnly)
            ->postJson('/api/v1/market/sales', ['account_id' => $account->id, 'resource' => 'coal', 'amount' => 1], $this->idempotencyHeader())
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'market:write');
        $this->withPlainApiToken($readOnly)
            ->postJson('/api/v1/lottery/tickets', ['account_id' => $account->id, 'quantity' => 1], $this->idempotencyHeader())
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'market:write');

        $this->assertSame(0, MarketTransaction::query()->count());
        $this->assertSame(0, LotteryTicket::query()->count());
    }

    public function test_trade_price_averages_keep_their_original_shape(): void
    {
        [$user] = $this->createMember();
        $this->seedTradePrices(100);

        $response = $this->withApiToken($user, ['market:read'])
            ->getJson('/api/v1/trade-prices/average-24h')
            ->assertOk()
            ->assertJsonPath('window_hours', 24)
            ->assertJsonPath('prices.coal', 100)
            ->assertJsonPath('prices.credits', 100);

        $this->assertSame(['window_hours', 'prices'], array_keys($response->json()));
    }

    public function test_money_moving_market_routes_keep_the_website_safeguards(): void
    {
        $this->assertContains(
            EnsureApiIdempotency::class.':required',
            $this->routeMiddleware('api.v1.market.sales.store'),
        );

        $lottery = $this->routeMiddleware('api.v1.lottery.tickets.store');

        $this->assertContains(EnsureApiIdempotency::class.':required', $lottery);
        $this->assertContains(ThrottleRequests::class.':lottery-purchases', $lottery);
    }

    public function test_market_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.market.', 'api.v1.lottery.', 'api.v1.trade-prices.');
    }

    private function seedTradePrices(int $price): void
    {
        TradePrice::query()->create([
            'date' => '2026-12-16',
            ...array_fill_keys(PWHelperService::resources(false), $price),
            'credits' => $price,
        ]);
    }

    private function createMarketResource(
        string $resource,
        float $adjustmentPercent = 0,
        float $cap = 100,
        bool $enabled = true,
    ): MarketResource {
        return MarketResource::query()->updateOrCreate(['resource' => $resource], [
            'is_enabled' => $enabled,
            'adjustment_percent' => $adjustmentPercent,
            'buy_cap_remaining' => $cap,
        ]);
    }

    private function createSale(int $userId, int $nationId, int $accountId): MarketTransaction
    {
        return MarketTransaction::query()->create([
            'user_id' => $userId,
            'nation_id' => $nationId,
            'account_id' => $accountId,
            'resource' => 'coal',
            'amount' => 2.5,
            'adjustment_percent' => 10,
            'final_price' => 110,
            'money_paid' => 275,
        ]);
    }

    private function createTicket(LotteryDrawing $drawing, int $userId, int $nationId, int $accountId, string $code): LotteryTicket
    {
        $purchase = LotteryPurchase::query()->create([
            'idempotency_key' => (string) str()->uuid(),
            'lottery_drawing_id' => $drawing->id,
            'user_id' => $userId,
            'nation_id' => $nationId,
            'account_id' => $accountId,
            'quantity' => 1,
            'total_cost' => 50000,
            'jackpot_contribution' => 45000,
        ]);

        return LotteryTicket::query()->create([
            'lottery_drawing_id' => $drawing->id,
            'lottery_purchase_id' => $purchase->id,
            'user_id' => $userId,
            'nation_id' => $nationId,
            'account_id' => $accountId,
            'code' => $code,
            'price_paid' => 50000,
            'jackpot_contribution' => 45000,
        ]);
    }
}
