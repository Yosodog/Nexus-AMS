<?php

namespace Tests\Feature\API\V1\Staff\Programs;

use App\Enums\LoanStatus;
use App\Models\Account;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\Nation;
use App\Notifications\LoanNotification;
use App\Services\AuthoritativeNationMembershipService;
use App\Services\SettingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\BuildsTestUsers;
use Tests\Concerns\InteractsWithApiTokens;
use Tests\FeatureTestCase;

class StaffLoansApiTest extends FeatureTestCase
{
    use BuildsProgramFixtures;
    use BuildsTestUsers;
    use InteractsWithApiTokens;
    use RefreshDatabase;

    private const TERMS = ['amount' => 225000.50, 'interest_rate' => 6.5, 'term_weeks' => 16];

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpProgramFixtures();
        $this->allowDangerousEndpoints();
        SettingService::setLoanApplicationsEnabled(true);
        SettingService::setLoanPaymentsEnabled(true);
    }

    public function test_staff_can_list_and_filter_loans(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        [, $otherNation, $otherAccount] = $this->createMemberWithAccount(777002);
        $pending = $this->createPendingLoan($nation, $account);
        $active = $this->createActiveLoan($otherNation, $otherAccount);
        $this->createActiveLoan($otherNation, $otherAccount, ['status' => LoanStatus::Paid, 'remaining_balance' => 0]);
        $staff = $this->createStaff(['view-loans']);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/loans')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.pending_count', 1);

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/loans?status=pending')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $pending->id)
            ->assertJsonPath('data.0.status', 'pending')
            ->assertJsonPath('data.0.amount', 250000)
            ->assertJsonPath('data.0.interest_rate', null)
            ->assertJsonPath('data.0.nation.id', $nation->id)
            ->assertJsonMissingPath('data.0.current')
            ->assertJsonMissingPath('data.0.detail');

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/loans?status=active')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $active->id)
            ->assertJsonPath('data.0.status', 'approved')
            ->assertJsonPath('data.0.remaining_balance', 250000)
            ->assertJsonPath('data.0.current.total_owed', 250000)
            ->assertJsonPath('data.0.current.days_to_due', 7);

        $this->assertSame(
            ['amount_due', 'interest_due', 'total_owed', 'cycle_start', 'cycle_end', 'cycle_paid', 'cycle_remaining', 'days_to_due'],
            array_keys($response->json('data.0.current')),
        );

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson("/api/v1/admin/loans?nation_id={$nation->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/loans?status=forgiven')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_staff_can_read_one_loan_with_its_schedule_and_payments(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createActiveLoan($nation, $account);
        LoanPayment::query()->create([
            'loan_id' => $loan->id,
            'account_id' => $account->id,
            'amount' => 22000,
            'principal_paid' => 9500,
            'interest_paid' => 12500,
            'payment_date' => now()->subDay(),
        ]);
        $staff = $this->createStaff(['view-loans']);

        $response = $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson("/api/v1/admin/loans/{$loan->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $loan->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.interest_rate', 5)
            ->assertJsonPath('data.term_weeks', 12)
            ->assertJsonPath('data.detail.payments_enabled', true)
            ->assertJsonPath('data.detail.paid.total', 22000)
            ->assertJsonPath('data.detail.paid.principal', 9500)
            ->assertJsonPath('data.detail.paid.interest', 12500)
            ->assertJsonCount(12, 'data.detail.amortization_schedule')
            ->assertJsonPath('data.detail.amortization_schedule.0.week', 1)
            ->assertJsonCount(1, 'data.detail.payments')
            ->assertJsonPath('data.detail.payments.0.amount', 22000)
            ->assertJsonPath('data.detail.payments.0.account.name', 'Primary');

        $this->assertSame(
            ['id', 'status', 'nation_id', 'nation', 'account_id', 'amount', 'interest_rate', 'term_weeks', 'remaining_balance', 'scheduled_weekly_payment', 'past_due_amount', 'accrued_interest_due', 'approved_at', 'next_due_date', 'created_at', 'updated_at', 'current', 'detail'],
            array_keys($response->json('data')),
        );

        $this->withApiToken($staff, ['staff-programs:read'])
            ->getJson('/api/v1/admin/loans/999999')
            ->assertNotFound();
    }

    public function test_approving_pays_the_member_once_and_a_second_approve_pays_nothing(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createPendingLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);
        $headers = $this->idempotencyHeaders();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", self::TERMS, $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $loan->id)
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.amount', 225000.5)
            ->assertJsonPath('data.remaining_balance', 225000.5)
            ->assertJsonPath('data.interest_rate', 6.5)
            ->assertJsonPath('data.term_weeks', 16);

        $loan->refresh();
        $this->assertSame(LoanStatus::Approved, $loan->status);
        $this->assertNull($loan->pending_key);
        $this->assertSame('225000.50', number_format((float) $account->fresh()->money, 2, '.', ''));
        $this->assertDatabaseHas('manual_transactions', ['account_id' => $account->id, 'admin_id' => $staff->id, 'money' => 225000.5]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'loan_approved', 'actor_id' => $staff->id]);
        Notification::assertSentTo($nation, LoanNotification::class);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", self::TERMS, $headers)
            ->assertOk()
            ->assertHeader('Idempotent-Replayed', 'true');

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", self::TERMS, $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan']);

        $this->assertSame('225000.50', number_format((float) $account->fresh()->money, 2, '.', ''));
        $this->assertDatabaseCount('manual_transactions', 1);
    }

    public function test_approval_terms_are_validated_like_the_admin_form(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createPendingLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", [
                'amount' => 250000.01,
                'interest_rate' => 101,
                'term_weeks' => 53,
            ], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'interest_rate', 'term_weeks']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['amount', 'interest_rate', 'term_weeks']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", self::TERMS)
            ->assertStatus(400)
            ->assertJsonPath('code', 'idempotency_key_required');

        $this->assertSame(LoanStatus::Pending, $loan->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approving_correcting_and_marking_paid_are_dangerous_and_denying_is_not(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $pending = $this->createPendingLoan($nation, $account);
        $active = $this->createActiveLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);
        $calls = [
            ['POST', "/api/v1/admin/loans/{$pending->id}/approve", self::TERMS],
            ['PUT', "/api/v1/admin/loans/{$active->id}", $this->updatePayload()],
            ['POST', "/api/v1/admin/loans/{$active->id}/mark-paid", []],
        ];

        foreach ($calls as [$method, $url, $payload]) {
            $this->allowDangerousEndpoints(false);

            $this->withApiToken($staff, $this->payoutScopes())
                ->json($method, $url, $payload, $this->idempotencyHeaders())
                ->assertForbidden()
                ->assertJsonPath('code', 'dangerous_endpoints_disabled');

            $this->allowDangerousEndpoints();

            $this->withApiToken($staff, ['staff-programs:write'])
                ->json($method, $url, $payload, $this->idempotencyHeaders())
                ->assertForbidden()
                ->assertJsonPath('code', 'scope_missing')
                ->assertJsonPath('required_scope', 'staff-finance:payouts');

            $this->withApiToken($staff, $this->payoutScopes())
                ->json($method, $url, $payload)
                ->assertStatus(400)
                ->assertJsonPath('code', 'idempotency_key_required');
        }

        $this->assertSame(LoanStatus::Pending, $pending->fresh()->status);
        $this->assertSame(1, $pending->fresh()->pending_key);
        $this->assertSame(LoanStatus::Approved, $active->fresh()->status);
        $this->assertSame(250000.0, (float) $active->fresh()->amount);
        $this->assertSame(250000.0, (float) $active->fresh()->remaining_balance);
        $this->assertSame(5.0, (float) $active->fresh()->interest_rate);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseCount('manual_transactions', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        Notification::assertNothingSent();

        $this->allowDangerousEndpoints(false);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/loans/{$pending->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_approval_is_refused_when_the_member_left_the_alliance(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createPendingLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);
        $membership = $this->createStub(AuthoritativeNationMembershipService::class);
        $membership->method('validate')->willThrowException(ValidationException::withMessages([
            'alliance' => 'The recipient is no longer a member of the required alliance.',
        ]));
        $this->app->instance(AuthoritativeNationMembershipService::class, $membership);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/approve", self::TERMS, $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['alliance']);

        $this->assertSame(LoanStatus::Pending, $loan->fresh()->status);
        $this->assertSame(0.0, (float) $account->fresh()->money);
    }

    public function test_staff_cannot_act_on_their_own_loan_without_the_bypass_permission(): void
    {
        [$staff, $nation, $account] = $this->createMemberWithAccount(777050, admin: true);
        $staff = $this->grantPermissions($staff, ['manage-loans']);
        $pending = $this->createPendingLoan($nation, $account);
        $active = $this->createActiveLoan($nation, $account);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$pending->id}/approve", self::TERMS, $this->idempotencyHeaders())
            ->assertForbidden()
            ->assertJsonPath('message', 'You cannot approve your own loan request.');

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/loans/{$pending->id}/deny")
            ->assertForbidden();

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/loans/{$active->id}", $this->updatePayload(), $this->idempotencyHeaders())
            ->assertForbidden();

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$active->id}/mark-paid", [], $this->idempotencyHeaders())
            ->assertForbidden();

        $this->assertSame(LoanStatus::Pending, $pending->fresh()->status);
        $this->assertSame(LoanStatus::Approved, $active->fresh()->status);
        $this->assertSame(250000.0, (float) $active->fresh()->remaining_balance);
        $this->assertSame(0.0, (float) $account->fresh()->money);

        $staff = $this->grantPermissions($staff, ['bypass-self-restrictions']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$pending->id}/approve", self::TERMS, $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.status', 'approved');
    }

    public function test_staff_can_deny_a_pending_loan_once(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createPendingLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/loans/{$loan->id}/deny")
            ->assertOk()
            ->assertJsonPath('data.status', 'denied');

        $this->assertNull($loan->fresh()->pending_key);
        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'loan_denied', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, ['staff-programs:write'])
            ->postJson("/api/v1/admin/loans/{$loan->id}/deny")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan']);
    }

    public function test_staff_can_update_a_loan_without_payment_history(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createActiveLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);
        $payload = $this->updatePayload();

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/loans/{$loan->id}", $payload, $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.amount', 200000.25)
            ->assertJsonPath('data.interest_rate', 5.25)
            ->assertJsonPath('data.term_weeks', 16)
            ->assertJsonPath('data.remaining_balance', 150000.1);

        $loan->refresh();
        $this->assertSame($payload['next_due_date'], $loan->next_due_date->toDateString());
        $this->assertGreaterThan(0, (float) $loan->scheduled_weekly_payment);
        $this->assertDatabaseHas('audit_logs', ['action' => 'loan_updated', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/loans/{$loan->id}", [...$payload, 'remaining_balance' => 999999, 'next_due_date' => now()->subDay()->toDateString()], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['remaining_balance', 'next_due_date']);
    }

    public function test_a_loan_with_payment_history_cannot_be_edited(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createActiveLoan($nation, $account);
        LoanPayment::query()->create([
            'loan_id' => $loan->id,
            'account_id' => $account->id,
            'amount' => 22000,
            'principal_paid' => 9500,
            'interest_paid' => 12500,
            'payment_date' => now()->subDay(),
        ]);
        $staff = $this->createStaff(['manage-loans']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->putJson("/api/v1/admin/loans/{$loan->id}", $this->updatePayload(), $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan']);

        $this->assertSame(250000.0, (float) $loan->fresh()->amount);
    }

    public function test_staff_can_mark_an_active_loan_paid_once(): void
    {
        [, $nation, $account] = $this->createMemberWithAccount();
        $loan = $this->createActiveLoan($nation, $account);
        $pending = $this->createPendingLoan($nation, $account);
        $staff = $this->createStaff(['manage-loans']);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/mark-paid", [], $this->idempotencyHeaders())
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.remaining_balance', 0);

        $this->assertSame(0.0, (float) $account->fresh()->money);
        $this->assertDatabaseHas('audit_logs', ['action' => 'loan_marked_paid', 'actor_id' => $staff->id]);

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$loan->id}/mark-paid", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'already_paid');

        $this->withApiToken($staff, $this->payoutScopes())
            ->postJson("/api/v1/admin/loans/{$pending->id}/mark-paid", [], $this->idempotencyHeaders())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['loan']);

        $this->assertSame(LoanStatus::Pending, $pending->fresh()->status);
    }

    /**
     * @return array{amount: string, interest_rate: string, term_weeks: int, next_due_date: string, remaining_balance: string}
     */
    private function updatePayload(): array
    {
        return [
            'amount' => '200000.25',
            'interest_rate' => '5.25',
            'term_weeks' => 16,
            'next_due_date' => now()->addDays(10)->toDateString(),
            'remaining_balance' => '150000.10',
        ];
    }

    private function createPendingLoan(Nation $nation, Account $account): Loan
    {
        return Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 250000,
            'term_weeks' => 12,
            'status' => LoanStatus::Pending,
            'pending_key' => 1,
            'remaining_balance' => 250000,
            'weekly_interest_paid' => 0,
            'scheduled_weekly_payment' => 0,
            'past_due_amount' => 0,
            'accrued_interest_due' => 0,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createActiveLoan(Nation $nation, Account $account, array $overrides = []): Loan
    {
        return Loan::query()->create([
            'nation_id' => $nation->id,
            'account_id' => $account->id,
            'amount' => 250000,
            'term_weeks' => 12,
            'status' => LoanStatus::Approved,
            'pending_key' => null,
            'remaining_balance' => 250000,
            'weekly_interest_paid' => 0,
            'scheduled_weekly_payment' => 22000,
            'past_due_amount' => 0,
            'accrued_interest_due' => 0,
            'interest_rate' => 5,
            'approved_at' => now(),
            'next_due_date' => now()->addWeek(),
            ...$overrides,
        ]);
    }
}
