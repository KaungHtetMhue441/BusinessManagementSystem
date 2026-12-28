<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class CustomerCreditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = $this->userWith(Role::Admin);
    }

    public function test_customers_get_codes_and_unique_phones(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/customers', ['name' => 'Ali', 'phone' => '012-345 6789', 'credit_limit' => '500'])
            ->assertCreated()->assertJsonPath('data.code', 'C-00001')->assertJsonPath('data.available_credit', '500.00');
        $this->actingAs($this->admin)->postJson('/api/v1/customers', ['name' => 'Bala', 'phone' => '0198887777'])
            ->assertCreated()->assertJsonPath('data.code', 'C-00002')->assertJsonPath('data.status', 'active');
        $this->actingAs($this->admin)->postJson('/api/v1/customers', ['name' => '', 'phone' => '012-345 6789', 'credit_limit' => '1.005'])
            ->assertJsonValidationErrors(['name', 'phone', 'credit_limit']);
        $this->actingAs($this->admin)->getJson('/api/v1/customers?search=Bal')->assertJsonCount(1, 'data');
    }

    public function test_only_authorised_roles_can_touch_credit(): void
    {
        $cashier = $this->userWith(Role::Cashier);
        $customer = Customer::factory()->create();

        $this->actingAs($cashier)->postJson('/api/v1/customers', ['name' => 'A', 'phone' => '0111111111', 'credit_limit' => '10'])->assertForbidden();
        $this->actingAs($cashier)->postJson('/api/v1/customers', ['name' => 'A', 'phone' => '0111111111'])->assertCreated();
        $this->actingAs($cashier)->putJson("/api/v1/customers/{$customer->id}/credit-limit", ['credit_limit' => '10'])->assertForbidden();
        $this->actingAs($cashier)->postJson("/api/v1/customers/{$customer->id}/opening-balances", ['amount' => '10', 'note' => 'x'])->assertForbidden();
        $this->actingAs($this->userWith(Role::Staff))->postJson("/api/v1/customers/{$customer->id}/repayments", [])->assertForbidden();
    }

    public function test_repayments_clear_the_oldest_debt_first_and_keep_the_ledger_consistent(): void
    {
        $customer = $this->customerOwing('100.10', '50.20');

        $this->repay($customer, '120.15')->assertCreated();

        $debts = $customer->debts()->orderBy('id')->get();
        $this->assertSame(['0.00', '30.15'], $debts->pluck('outstanding_amount')->all());
        $this->assertSame(['paid', 'partial'], $debts->pluck('status.value')->all());
        $this->assertBalance($customer, '30.15');
    }

    public function test_overpayment_is_rejected_and_a_retry_does_not_pay_twice(): void
    {
        $customer = $this->customerOwing('100');
        $key = (string) Str::uuid();

        $this->repay($customer, '100.01')->assertJsonValidationErrorFor('amount');
        $first = $this->repay($customer, '40', $key)->assertCreated()->json('data.id');
        $this->repay($customer, '40', $key)->assertCreated()->assertJsonPath('data.id', $first);
        $this->repay($customer, '41', $key)->assertJsonValidationErrorFor('idempotency_key');

        $this->assertDatabaseCount('payments', 1);
        $this->assertBalance($customer, '60.00');
    }

    public function test_a_reversal_restores_the_debt_once(): void
    {
        $customer = $this->customerOwing('100', '50');
        $id = $this->repay($customer, '120')->json('data.id');

        $this->actingAs($this->admin)->postJson("/api/v1/payments/{$id}/reverse")->assertCreated();
        $this->actingAs($this->admin)->postJson("/api/v1/payments/{$id}/reverse")->assertJsonValidationErrorFor('payment');

        $this->assertSame(['open', 'open'], $customer->debts()->orderBy('id')->get()->pluck('status.value')->all());
        $this->assertDatabaseCount('payments', 2);
        $this->assertBalance($customer, '150.00');
        $this->actingAs($this->admin)->getJson("/api/v1/customers/{$customer->id}/transactions")
            ->assertOk()->assertJsonCount(6, 'data')->assertJsonPath('data.0.type', 'reversal')->assertJsonPath('data.0.payment.reversible', false);
    }

    public function test_an_unpaid_opening_balance_can_be_cancelled(): void
    {
        $customer = $this->customerOwing('100', '50');
        [$first, $second] = $customer->debts()->orderBy('id')->get()->all();
        $this->repay($customer, '10');

        $this->actingAs($this->admin)->postJson("/api/v1/debts/{$first->id}/cancel")->assertJsonValidationErrorFor('debt');
        $this->actingAs($this->admin)->postJson("/api/v1/debts/{$second->id}/cancel")->assertNoContent();

        $this->assertBalance($customer, '90.00');
    }

    private function customerOwing(string ...$amounts): Customer
    {
        $customer = Customer::factory()->create();

        foreach ($amounts as $amount) {
            $this->actingAs($this->admin)
                ->postJson("/api/v1/customers/{$customer->id}/opening-balances", ['amount' => $amount, 'note' => 'Old book'])
                ->assertCreated();
        }

        return $customer;
    }

    private function repay(Customer $customer, string $amount, ?string $key = null)
    {
        return $this->actingAs($this->admin)->postJson("/api/v1/customers/{$customer->id}/repayments", [
            'amount' => $amount, 'payment_method_id' => PaymentMethod::first()->id, 'idempotency_key' => $key ?? (string) Str::uuid(),
        ]);
    }

    private function assertBalance(Customer $customer, string $expected): void
    {
        $customer->refresh();

        $this->assertSame($expected, $customer->debt_balance);
        $this->assertSame($expected, bcadd((string) $customer->debts()->sum('outstanding_amount'), '0', 2));
        $this->assertSame($expected, bcadd((string) $customer->debtTransactions()->sum('amount'), '0', 2));
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }
}
