<?php

namespace Tests\Feature\API\V1\Accounts;

use App\Jobs\SendBank;
use App\Models\AutoWithdrawSetting;
use Illuminate\Support\Facades\Queue;

/**
 * The website and the API share the same request classes and services for these actions.
 * These checks keep the website's own behaviour pinned while the API builds on it.
 */
class SharedWebActionsTest extends AccountsApiTestCase
{
    public function test_the_website_still_creates_accounts_with_the_shared_rules(): void
    {
        [$user] = $this->createMember(960001);

        $this->actingAs($user, 'web')
            ->post(route('accounts.create.post'), ['name' => 'War chest'])
            ->assertRedirect(route('accounts'))
            ->assertSessionHas('alert-message', 'Account created.');

        $this->assertDatabaseHas('accounts', ['nation_id' => 960001, 'name' => 'War chest']);

        $this->actingAs($user, 'web')
            ->from(route('accounts.create'))
            ->post(route('accounts.create.post'), ['name' => 'Primary'])
            ->assertRedirect(route('accounts.create'))
            ->assertSessionHasErrors(['name' => 'The name has already been taken.']);
    }

    public function test_the_website_still_moves_resources_between_own_accounts(): void
    {
        [$user, $primary] = $this->createMember(960002, ['money' => 500]);
        $savings = $this->createAccount(960002, 'Savings');

        $this->actingAs($user, 'web')
            ->post(route('accounts.transfer'), ['from' => $primary->id, 'to' => $savings->id, 'money' => 120])
            ->assertRedirect()
            ->assertSessionHas('alert-type', 'success')
            ->assertSessionHas('alert-message', 'Transfer successful!');

        $this->assertSame(380.0, (float) $primary->refresh()->money);
        $this->assertSame(120.0, (float) $savings->refresh()->money);
        $this->assertDatabaseHas('transactions', [
            'from_account_id' => $primary->id,
            'to_account_id' => $savings->id,
            'transaction_type' => 'transfer',
            'money' => 120,
        ]);

        $this->travel(61)->seconds();

        $this->actingAs($user, 'web')
            ->from(route('accounts'))
            ->post(route('accounts.transfer'), ['from' => $primary->id, 'to' => $savings->id, 'money' => 9999])
            ->assertRedirect(route('accounts'))
            ->assertSessionHasErrors(['money' => 'Insufficient money in source account. Available: 380.00']);
    }

    public function test_the_website_still_withdraws_to_the_members_nation(): void
    {
        $this->fakeWars();
        [$user, $primary] = $this->createMember(960003, ['money' => 500]);
        [, $foreign] = $this->createMember(960004, ['money' => 500]);

        $this->actingAs($user, 'web')
            ->post(route('accounts.transfer'), ['from' => $primary->id, 'to' => 'nation', 'money' => 200])
            ->assertRedirect()
            ->assertSessionHas('alert-type', 'success')
            ->assertSessionHas('alert-message', 'Transfer successful!');

        $this->assertSame(300.0, (float) $primary->refresh()->money);
        Queue::assertPushed(SendBank::class, 1);

        $this->actingAs($user, 'web')
            ->from(route('accounts'))
            ->post(route('accounts.transfer'), ['from' => $foreign->id, 'to' => 'nation', 'money' => 200])
            ->assertRedirect(route('accounts'))
            ->assertSessionHasErrors(['from' => 'You do not own the source account.']);

        $this->assertSame(500.0, (float) $foreign->refresh()->money);
    }

    public function test_the_website_still_saves_auto_withdraw_settings(): void
    {
        [$user, $account] = $this->createMember(960005);
        [, $foreign] = $this->createMember(960006);
        $settings = array_fill_keys(array_slice(self::RESOURCES, 1), [
            'account_id' => $account->id,
            'threshold' => 0,
            'withdraw_amount' => 0,
            'enabled' => 0,
        ]);
        $settings['food'] = ['account_id' => $account->id, 'threshold' => 5000, 'withdraw_amount' => 2500, 'enabled' => 1];

        $this->actingAs($user, 'web')
            ->post(route('auto-withdraw.update'), ['settings' => $settings])
            ->assertRedirect(route('accounts'))
            ->assertSessionHas('alert-message', 'Auto withdraw settings updated.');

        $this->assertSame(11, AutoWithdrawSetting::query()->where('nation_id', 960005)->count());
        $this->assertDatabaseHas('auto_withdraw_settings', [
            'nation_id' => 960005,
            'resource' => 'food',
            'threshold' => 5000,
            'withdraw_amount' => 2500,
            'enabled' => 1,
        ]);

        $settings['coal']['account_id'] = $foreign->id;

        $this->actingAs($user, 'web')
            ->from(route('accounts'))
            ->post(route('auto-withdraw.update'), ['settings' => $settings])
            ->assertRedirect(route('accounts'))
            ->assertSessionHasErrors('settings.coal.account_id');

        $this->assertDatabaseMissing('auto_withdraw_settings', ['account_id' => $foreign->id]);
    }
}
