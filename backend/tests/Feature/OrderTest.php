<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Product $cola;

    private Product $dish;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = $this->userWith(Role::Admin);
        $this->cashier = $this->userWith(Role::Cashier);
        $category = Category::factory()->create();
        $unit = Unit::where('name', 'can')->first();
        $this->cola = Product::factory()->create(['category_id' => $category->id, 'base_unit_id' => $unit->id, 'selling_price' => '3.50']);
        $this->dish = Product::factory()->create(['category_id' => $category->id, 'base_unit_id' => $unit->id, 'selling_price' => '12.00', 'type' => 'menu_item', 'track_stock' => false]);
        app(StockDocumentService::class)->adjust($this->admin, [
            'reason' => 'opening', 'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $this->cola->id, 'quantity_change' => '10', 'unit_cost' => '2']],
        ]);
    }

    public function test_a_cash_sale_deducts_goods_but_not_menu_items(): void
    {
        $order = $this->order([[$this->cola, '2'], [$this->dish, '1']]);
        $this->assertSame('19.00', $order->total);
        $this->assertStock('10.000');

        $this->complete($order, '19.00')->assertOk()
            ->assertJsonPath('data.payment_status', 'paid')->assertJsonPath('data.tax', '0.00')->assertJsonMissingPath('data.items.0.unit_cost');
        $this->assertNotNull($order->fresh()->completed_at);
        $this->complete($order, '19.00')->assertJsonValidationErrorFor('order');

        $this->assertStock('8.000');
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertSame('2.0000', $order->items()->where('product_id', $this->cola->id)->value('unit_cost'));
    }

    public function test_the_client_cannot_set_prices_and_bad_orders_are_rejected(): void
    {
        $order = $this->order([[$this->cola, '1', ['unit_price' => '0.01', 'line_total' => '0.01']]]);
        $this->assertSame('3.50', $order->total);

        $this->complete($order, '4.00')->assertJsonValidationErrorFor('payments');
        $this->complete($order, '1.00', '0')->assertJsonValidationErrorFor('credit_amount');
        $this->complete($order, '1.00', '2.50')->assertJsonValidationErrorFor('customer_id');
        $this->actingAs($this->cashier)->putJson("/api/v1/orders/{$order->id}", $this->payload([[$this->cola, '1']], ['discount' => '1']))->assertForbidden();
        $this->assertStock('10.000');
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_running_out_of_stock_rolls_the_whole_sale_back(): void
    {
        $order = $this->order([[$this->cola, '11']]);

        $this->complete($order, '38.50')->assertJsonValidationErrorFor('items');

        $this->assertStock('10.000');
        $this->assertDatabaseCount('payments', 0);
        $this->assertSame('open', $order->refresh()->status->value);
    }

    public function test_credit_within_the_limit_creates_a_debt(): void
    {
        $customer = $this->customer('20');
        $order = $this->order([[$this->cola, '4']], $customer);

        $this->complete($order, '4.00', '10.00')->assertOk()->assertJsonPath('data.payment_status', 'partial');

        $this->assertSame('10.00', $customer->refresh()->debt_balance);
        $this->assertSame('10.00', $order->debt()->value('outstanding_amount'));
    }

    public function test_credit_over_the_limit_needs_approval_for_the_exact_amount(): void
    {
        $customer = $this->customer('5');
        $order = $this->order([[$this->cola, '4']], $customer);
        $this->complete($order, null, '14.00')->assertJsonValidationErrorFor('approval');

        $id = $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order->id}/credit-approvals", ['amount' => '14'])->assertCreated()->json('data.id');
        $this->actingAs($this->cashier)->postJson("/api/v1/credit-approvals/{$id}/decide", ['approve' => true])->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/v1/credit-approvals')->assertJsonCount(1, 'data');
        $this->actingAs($this->admin)->postJson("/api/v1/credit-approvals/{$id}/decide", ['approve' => true])->assertOk();
        $this->complete($order, '4.00', '10.00')->assertJsonValidationErrorFor('approval');
        $this->complete($order, null, '14.00')->assertOk()->assertJsonPath('data.payment_status', 'credit');

        $this->assertSame('14.00', $customer->refresh()->debt_balance);
        $this->assertDatabaseHas('credit_approvals', ['id' => $id, 'status' => 'used']);
    }

    public function test_staff_cannot_approve_their_own_credit_request(): void
    {
        $customer = $this->customer('5');
        $order = $this->order([[$this->cola, '4']], $customer);
        $id = $this->actingAs($this->admin)->postJson("/api/v1/orders/{$order->id}/credit-approvals", ['amount' => '14'])->assertCreated()->json('data.id');

        $this->actingAs($this->admin)->postJson("/api/v1/credit-approvals/{$id}/decide", ['approve' => true])
            ->assertJsonValidationErrorFor('approval');
        $this->assertDatabaseHas('credit_approvals', ['id' => $id, 'status' => 'pending']);
    }

    public function test_changing_an_order_expires_its_approval(): void
    {
        $customer = $this->customer('0');
        $order = $this->order([[$this->cola, '1']], $customer);
        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order->id}/credit-approvals", ['amount' => '3.50'])->assertCreated();

        $this->actingAs($this->cashier)->putJson("/api/v1/orders/{$order->id}", $this->payload([[$this->cola, '2']], ['customer_id' => $customer->id]))->assertOk();

        $this->assertDatabaseHas('credit_approvals', ['status' => 'expired']);
        $this->actingAs($this->admin)->getJson('/api/v1/credit-approvals')->assertJsonCount(0, 'data');
    }

    public function test_voiding_returns_stock_money_and_debt_once(): void
    {
        $customer = $this->customer('100');
        $order = $this->order([[$this->cola, '4']], $customer);
        $this->complete($order, '4.00', '10.00')->assertOk();

        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order->id}/void", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$order->id}/void", ['reason' => 'mistake'])->assertOk()->assertJsonPath('data.status', 'voided');
        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$order->id}/void", ['reason' => 'again'])->assertJsonValidationErrorFor('order');

        $this->assertStock('10.000');
        $this->assertSame('0.00', $customer->refresh()->debt_balance);
        $this->assertSame('20.00', $this->cola->inventoryBalance()->value('total_value'));
        $this->assertDatabaseHas('payments', ['purpose' => 'refund', 'direction' => 'out', 'amount' => 4]);
    }

    public function test_a_repaid_credit_order_cannot_be_voided_until_the_repayment_is_reversed(): void
    {
        $customer = $this->customer('100');
        $order = $this->order([[$this->cola, '2']], $customer);
        $this->complete($order, null, '7.00')->assertOk();
        $repayment = $this->actingAs($this->cashier)->postJson("/api/v1/customers/{$customer->id}/repayments", [
            'amount' => '3', 'payment_method_id' => PaymentMethod::first()->id, 'idempotency_key' => (string) Str::uuid(),
        ])->json('data.id');

        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$order->id}/void", ['reason' => 'x'])->assertJsonValidationErrorFor('order');
        $this->actingAs($this->admin)->postJson("/api/v1/payments/{$repayment}/reverse")->assertCreated();
        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$order->id}/void", ['reason' => 'x'])->assertOk();
        $this->assertSame('0.00', $customer->refresh()->debt_balance);
    }

    public function test_suppliers_are_paid_up_to_the_amount_owed_and_payments_can_be_reversed(): void
    {
        $purchase = $this->actingAs($this->admin)->postJson('/api/v1/purchases', [
            'items' => [['product_id' => $this->cola->id, 'unit_id' => $this->cola->base_unit_id, 'quantity' => '10', 'unit_cost' => '2']],
        ])->json('data.id');
        $pay = fn (string $amount) => $this->actingAs($this->admin)->postJson("/api/v1/purchases/{$purchase}/payments", [
            'amount' => $amount, 'payment_method_id' => PaymentMethod::first()->id, 'idempotency_key' => (string) Str::uuid(),
        ]);

        $pay('5')->assertJsonValidationErrorFor('amount');
        $this->actingAs($this->admin)->postJson("/api/v1/purchases/{$purchase}/receive")->assertOk();
        $id = $pay('15')->assertCreated()->json('data.id');
        $pay('5.01')->assertJsonValidationErrorFor('amount');
        $this->actingAs($this->admin)->postJson("/api/v1/payments/{$id}/reverse")->assertCreated();

        $this->assertDatabaseHas('purchases', ['id' => $purchase, 'paid_amount' => 0, 'payment_status' => 'unpaid']);
        $this->actingAs($this->admin)->getJson('/api/v1/payments')->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('totals.Cash', '0.00');
    }

    /**
     * @param  array<int, array{0: Product, 1: string, 2?: array<string, mixed>}>  $lines
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $lines, array $extra = []): array
    {
        return [
            'business_area' => 'grocery', 'order_type' => 'retail', 'idempotency_key' => (string) Str::uuid(),
            'items' => array_map(fn (array $line): array => [
                'product_id' => $line[0]->id, 'unit_id' => $line[0]->base_unit_id, 'quantity' => $line[1], ...($line[2] ?? []),
            ], $lines),
            ...$extra,
        ];
    }

    /**
     * @param  array<int, array{0: Product, 1: string, 2?: array<string, mixed>}>  $lines
     */
    private function order(array $lines, ?Customer $customer = null): Order
    {
        $id = $this->actingAs($this->cashier)->postJson('/api/v1/orders', $this->payload($lines, ['customer_id' => $customer?->id]))
            ->assertSuccessful()->json('data.id');

        return Order::findOrFail($id);
    }

    private function complete(Order $order, ?string $paid, string $credit = '0')
    {
        return $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order->id}/complete", [
            'credit_amount' => $credit,
            'payments' => $paid === null ? [] : [['payment_method_id' => PaymentMethod::first()->id, 'amount' => $paid]],
        ]);
    }

    private function customer(string $limit): Customer
    {
        return Customer::factory()->create(['credit_limit' => $limit]);
    }

    private function assertStock(string $quantity): void
    {
        $this->assertSame($quantity, $this->cola->inventoryBalance()->value('quantity'));
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }
}
