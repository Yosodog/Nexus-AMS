<?php

namespace Tests\Feature\API\V1\Programs;

use App\Enums\LoanStatus;
use App\Http\Middleware\Api\EnsureApiIdempotency;
use App\Http\Middleware\BlockWhenPWDown;
use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Nation;
use App\Services\PWHealthService;
use App\Services\SettingService;
use Illuminate\Support\Facades\Cache;

class LoanApiTest extends ProgramApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SettingService::setLoanApplicationsEnabled(true);
        SettingService::setLoanPaymentsEnabled(true);
    }

    public function test_the_loan_list_shows_the_callers_loans_with_payment_figures_for_active_ones(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, $otherNation, $otherAccount] = $this->createMember();
        $active = $this->createLoan($nation, $account, ['created_at' => now()->subDay()]);
        $pending = $this->createLoan($nation, $account, [
            'status' => LoanStatus::Pending,
            'pending_key' => 1,
            'interest_rate' => null,
            'approved_at' => null,
            'next_due_date' => null,
            'scheduled_weekly_payment' => 0,
        ]);
        $this->createLoan($otherNation, $otherAccount);

        $response = $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/loans')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.is_active', false)
            ->assertJsonPath('data.0.payment_summary', null)
            ->assertJsonPath('data.1.id', $active->id)
            ->assertJsonPath('data.1.status', 'approved')
            ->assertJsonPath('data.1.is_active', true)
            ->assertJsonPath('data.1.account.id', $account->id)
            ->assertJsonPath('data.1.account.name', 'Primary')
            ->assertJsonPath('data.1.remaining_balance', 100000)
            ->assertJsonPath('data.1.scheduled_weekly_payment', 10500)
            ->assertJsonPath('data.1.payment_summary.total_owed_now', 100000)
            ->assertJsonPath('meta.applications_open', true)
            ->assertJsonPath('meta.payments_enabled', true)
            ->assertJsonPath('meta.total', 2);

        $this->assertSame([
            'id', 'status', 'is_active', 'amount', 'interest_rate', 'term_weeks', 'remaining_balance',
            'scheduled_weekly_payment', 'past_due_amount', 'accrued_interest_due', 'account_id', 'account',
            'approved_at', 'next_due_date', 'created_at', 'updated_at', 'payment_summary',
        ], array_keys($response->json('data.1')));
        $this->assertSame([
            'next_payment_due', 'next_payment_preview', 'paid_this_cycle', 'remaining_to_scheduled',
            'cycle_start', 'cycle_end', 'interest_due_now', 'total_owed_now',
        ], array_keys($response->json('data.1.payment_summary')));
    }

    public function test_the_loan_list_can_be_filtered_by_status(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $active = $this->createLoan($nation, $account);
        $this->createLoan($nation, $account, ['status' => LoanStatus::Paid, 'remaining_balance' => 0]);

        $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/loans?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id);

        $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/loans?status=paid')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.status', 'paid');

        $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/loans?status=nonsense')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    }

    public function test_one_loan_is_returned_with_its_payments_and_schedule(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $loan = $this->createLoan($nation, $account);
        LoanPayment::query()->create([
            'loan_id' => $loan->id,
            'account_id' => $account->id,
            'amount' => 500,
            'principal_paid' => 400,
            'interest_paid' => 100,
            'payment_date' => now(),
        ]);

        $this->withApiToken($user, ['loans:read'])
            ->getJson("/api/v1/loans/{$loan->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $loan->id)
            ->assertJsonCount(1, 'data.payments')
            ->assertJsonPath('data.payments.0.amount', 500)
            ->assertJsonPath('data.payments.0.principal_paid', 400)
            ->assertJsonPath('data.payments.0.interest_paid', 100)
            ->assertJsonPath('data.payments.0.account.id', $account->id)
            ->assertJsonCount(10, 'data.amortization_schedule')
            ->assertJsonPath('data.amortization_schedule.0.week', 1)
            ->assertJsonPath('data.payment_summary.paid_this_cycle', 500);
    }

    public function test_another_members_loan_looks_exactly_like_a_missing_loan(): void
    {
        [$user] = $this->createMember();
        [, $otherNation, $otherAccount] = $this->createMember();
        $otherLoan = $this->createLoan($otherNation, $otherAccount);
        $token = $this->createApiToken($user, ['loans:read', 'loans:write']);

        $foreign = $this->withPlainApiToken($token)->getJson("/api/v1/loans/{$otherLoan->id}")->assertNotFound();
        $missing = $this->withPlainApiToken($token)->getJson('/api/v1/loans/'.($otherLoan->id + 1000))->assertNotFound();

        $this->assertSame(
            str_replace((string) ($otherLoan->id + 1000), 'ID', $missing->json('message')),
            str_replace((string) $otherLoan->id, 'ID', $foreign->json('message')),
        );

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$otherLoan->id}/payments", [
                'account_id' => $otherAccount->id,
                'amount' => 100,
            ], $this->idempotencyHeader())
            ->assertNotFound();

        $this->assertDatabaseCount('loan_payments', 0);
    }

    public function test_loan_endpoints_need_their_scopes(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $loan = $this->createLoan($nation, $account);

        $this->withApiToken($user, ['grants:read'])
            ->getJson('/api/v1/loans')
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'loans:read');

        $readOnly = $this->createApiToken($user, ['loans:read']);

        $this->withPlainApiToken($readOnly)
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $account->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing')
            ->assertJsonPath('required_scope', 'loans:write');

        $this->withPlainApiToken($readOnly)
            ->postJson("/api/v1/loans/{$loan->id}/payments", [
                'account_id' => $account->id,
                'amount' => 100,
            ], $this->idempotencyHeader())
            ->assertForbidden()
            ->assertJsonPath('code', 'scope_missing');

        $this->assertSame(1, Loan::query()->count());
        $this->assertDatabaseCount('loan_payments', 0);
    }

    public function test_a_member_can_apply_for_a_loan(): void
    {
        [$user, $nation, $account] = $this->createMember();

        $this->withApiToken($user, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $account->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.amount', 250000)
            ->assertJsonPath('data.term_weeks', 12)
            ->assertJsonPath('data.account.id', $account->id)
            ->assertJsonPath('data.payment_summary', null);

        $this->assertDatabaseHas('loans', [
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 250000,
            'term_weeks' => 12,
            'status' => LoanStatus::Pending,
            'pending_key' => 1,
        ]);
    }

    public function test_a_loan_application_needs_an_idempotency_key_and_a_retry_does_not_apply_twice(): void
    {
        [$user, , $account] = $this->createMember();
        $token = $this->createApiToken($user, ['loans:write']);
        $body = ['amount' => 250000, 'account_id' => $account->id, 'term_weeks' => 12];

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/loans/applications', $body)
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(0, Loan::query()->count());

        $headers = $this->idempotencyHeader('loan-application-1');
        $first = $this->withPlainApiToken($token)->postJson('/api/v1/loans/applications', $body, $headers)->assertCreated();
        $second = $this->withPlainApiToken($token)->postJson('/api/v1/loans/applications', $body, $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertSame(1, Loan::query()->count());
    }

    public function test_applications_are_refused_while_loan_applications_are_closed(): void
    {
        [$user, , $account] = $this->createMember();
        SettingService::setLoanApplicationsEnabled(false);

        $this->withApiToken($user, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $account->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'request_rejected')
            ->assertJsonPath('message', 'Loan applications are currently closed.');

        $this->assertSame(0, Loan::query()->count());

        $this->withApiToken($user, ['loans:read'])
            ->getJson('/api/v1/loans')
            ->assertOk()
            ->assertJsonPath('meta.applications_open', false);
    }

    public function test_an_application_cannot_name_another_members_account(): void
    {
        [$user] = $this->createMember();
        [, , $otherAccount] = $this->createMember();

        $this->withApiToken($user, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $otherAccount->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => "You don't own that account"]);

        $this->assertSame(0, Loan::query()->count());
    }

    public function test_a_second_pending_application_is_refused(): void
    {
        [$user, $nation, $account] = $this->createMember();
        $this->createLoan($nation, $account, ['status' => LoanStatus::Pending, 'pending_key' => 1]);

        $this->withApiToken($user, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $account->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan' => 'You already have a pending loan application.']);

        $this->assertSame(1, Loan::query()->count());
    }

    public function test_applications_are_validated_like_the_website_form(): void
    {
        [$user, , $account] = $this->createMember();

        $this->withApiToken($user, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 5000,
                'account_id' => 999999,
                'term_weeks' => 80,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'account_id', 'term_weeks']);

        $this->assertSame(0, Loan::query()->count());
    }

    public function test_applicants_and_outsiders_cannot_apply(): void
    {
        [$applicant, , $applicantAccount] = $this->createMember(['alliance_position' => 'APPLICANT', 'alliance_position_id' => 1]);
        [$outsider, , $outsiderAccount] = $this->createMember(['alliance_id' => 4242]);

        $this->withApiToken($applicant, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $applicantAccount->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance' => 'Applicants are not eligible for financial aid.']);

        $this->withApiToken($outsider, ['loans:write'])
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $outsiderAccount->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance' => 'You are not a member of the required alliance.']);

        $this->assertSame(0, Loan::query()->count());
    }

    public function test_a_member_can_pay_toward_their_loan(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 50000]);
        $loan = $this->createLoan($nation, $account);

        $this->withApiToken($user, ['loans:write'])
            ->postJson("/api/v1/loans/{$loan->id}/payments", [
                'account_id' => $account->id,
                'amount' => 20000,
            ], $this->idempotencyHeader())
            ->assertCreated()
            ->assertJsonPath('data.payment.amount', 20000)
            ->assertJsonPath('data.payment.principal_paid', 20000)
            ->assertJsonPath('data.payment.interest_paid', 0)
            ->assertJsonPath('data.payment.account.id', $account->id)
            ->assertJsonPath('data.loan.id', $loan->id)
            ->assertJsonPath('data.loan.remaining_balance', 80000)
            ->assertJsonCount(1, 'data.loan.payments');

        $this->assertEquals(30000, $account->fresh()->money);
        $this->assertEquals(80000, $loan->fresh()->remaining_balance);
        $this->assertDatabaseHas('loan_payments', ['loan_id' => $loan->id, 'account_id' => $account->id, 'amount' => 20000]);
    }

    public function test_a_retried_payment_with_the_same_key_is_charged_once(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 50000]);
        $loan = $this->createLoan($nation, $account);
        $token = $this->createApiToken($user, ['loans:write']);
        $body = ['account_id' => $account->id, 'amount' => 20000];
        $headers = $this->idempotencyHeader('loan-payment-1');

        $this->withPlainApiToken($token)->postJson("/api/v1/loans/{$loan->id}/payments", $body)
            ->assertBadRequest()
            ->assertJsonPath('code', 'idempotency_key_required');
        $this->withPlainApiToken($token)->postJson("/api/v1/loans/{$loan->id}/payments", $body, $headers)->assertCreated();
        $this->withPlainApiToken($token)->postJson("/api/v1/loans/{$loan->id}/payments", $body, $headers)
            ->assertCreated()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->assertDatabaseCount('loan_payments', 1);
        $this->assertEquals(30000, $account->fresh()->money);
    }

    public function test_a_payment_must_come_from_one_of_the_callers_accounts(): void
    {
        [$user, $nation, $account] = $this->createMember();
        [, , $otherAccount] = $this->createMember(accountAttributes: ['money' => 50000]);
        $loan = $this->createLoan($nation, $account);

        $this->withApiToken($user, ['loans:write'])
            ->postJson("/api/v1/loans/{$loan->id}/payments", [
                'account_id' => $otherAccount->id,
                'amount' => 20000,
            ], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account_id' => 'You do not own this account.']);

        $this->assertEquals(50000, $otherAccount->fresh()->money);
        $this->assertDatabaseCount('loan_payments', 0);
    }

    public function test_payments_are_refused_for_the_same_reasons_as_on_the_website(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 1000]);
        $frozen = $this->createAccount($nation, ['name' => 'Frozen', 'money' => 500000, 'frozen' => true]);
        $rich = $this->createAccount($nation, ['name' => 'Rich', 'money' => 500000]);
        $loan = $this->createLoan($nation, $account);
        $paid = $this->createLoan($nation, $account, ['status' => LoanStatus::Paid, 'remaining_balance' => 0]);
        $token = $this->createApiToken($user, ['loans:write']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$loan->id}/payments", ['account_id' => $account->id, 'amount' => 20000], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account' => 'Insufficient funds in selected account.']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$loan->id}/payments", ['account_id' => $frozen->id, 'amount' => 20000], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['account' => 'This account is frozen. Withdrawals are disabled.']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$loan->id}/payments", ['account_id' => $rich->id, 'amount' => 200000], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount' => 'You tried to pay more than what is currently owed on the loan.']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$paid->id}/payments", ['account_id' => $rich->id, 'amount' => 100], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan_id' => 'This loan is not in a repayable state.']);

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$loan->id}/payments", ['account_id' => $rich->id, 'amount' => 0], $this->idempotencyHeader())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount']);

        $this->assertDatabaseCount('loan_payments', 0);
        $this->assertEquals(500000, $rich->fresh()->money);
        $this->assertEquals(500000, $frozen->fresh()->money);
    }

    public function test_loan_writes_stop_while_the_game_api_is_down_and_reads_keep_working(): void
    {
        [$user, $nation, $account] = $this->createMember(accountAttributes: ['money' => 50000]);
        $loan = $this->createLoan($nation, $account);
        $token = $this->createApiToken($user, ['loans:read', 'loans:write']);
        Cache::put(PWHealthService::CACHE_KEY_STATUS, false, 600);

        $this->withPlainApiToken($token)
            ->postJson('/api/v1/loans/applications', [
                'amount' => 250000,
                'account_id' => $account->id,
                'term_weeks' => 12,
            ], $this->idempotencyHeader())
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'game_api_unavailable');

        $this->withPlainApiToken($token)
            ->postJson("/api/v1/loans/{$loan->id}/payments", ['account_id' => $account->id, 'amount' => 100], $this->idempotencyHeader())
            ->assertServiceUnavailable()
            ->assertJsonPath('code', 'game_api_unavailable');

        $this->withPlainApiToken($token)->getJson('/api/v1/loans')->assertOk();

        $this->assertSame(1, Loan::query()->count());
        $this->assertDatabaseCount('loan_payments', 0);
    }

    public function test_money_moving_loan_routes_keep_the_website_safeguards(): void
    {
        foreach (['api.v1.loans.applications.store', 'api.v1.loans.payments.store'] as $routeName) {
            $middleware = $this->routeMiddleware($routeName);

            $this->assertContains(BlockWhenPWDown::class, $middleware, $routeName);
            $this->assertContains(EnsureApiIdempotency::class.':required', $middleware, $routeName);
        }
    }

    public function test_loan_routes_are_documented(): void
    {
        $this->assertApiRoutesDocumented('api.v1.loans.');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createLoan(Nation $nation, Account $account, array $overrides = []): Loan
    {
        $loan = Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 100000,
            'interest_rate' => 0.5,
            'term_weeks' => 10,
            'status' => LoanStatus::Approved,
            'pending_key' => null,
            'remaining_balance' => 100000,
            'weekly_interest_paid' => 0,
            'scheduled_weekly_payment' => 10500,
            'past_due_amount' => 0,
            'accrued_interest_due' => 0,
            'approved_at' => now(),
            'next_due_date' => now()->addDays(7),
            ...collect($overrides)->except('created_at')->all(),
        ]);

        if (array_key_exists('created_at', $overrides)) {
            $loan->forceFill(['created_at' => $overrides['created_at']])->save();
        }

        return $loan;
    }
}
