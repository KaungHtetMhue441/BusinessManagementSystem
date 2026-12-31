<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockDocumentService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private User $accountant;

    private User $manager;

    private Product $cola;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create()->assignRole(Role::Admin);
        $this->cashier = User::factory()->create()->assignRole(Role::Cashier);
        $this->accountant = User::factory()->create()->assignRole(Role::Accountant);
        $this->manager = User::factory()->create()->assignRole(Role::Manager);

        $this->cola = Product::factory()->create([
            'category_id' => Category::factory()->create()->id,
            'base_unit_id' => Unit::where('name', 'can')->firstOrFail()->id,
            'selling_price' => '3.50',
        ]);
        app(StockDocumentService::class)->adjust($this->admin, [
            'reason' => 'opening', 'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $this->cola->id, 'quantity_change' => '20', 'unit_cost' => '2']],
        ]);
    }

    public function test_daily_sales_summarises_orders_collections_and_voids(): void
    {
        $this->completedOrder('7.00');
        $second = $this->completedOrder('7.00');
        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$second->id}/void", ['reason' => 'x'])->assertOk();

        $this->actingAs($this->cashier)->getJson('/api/v1/reports/daily-sales')->assertForbidden();
        $data = $this->actingAs($this->accountant)->getJson('/api/v1/reports/daily-sales')->assertOk()->json('data');

        $this->assertSame(1, $data['sales']['orders']);
        $this->assertEquals('7.00', $data['sales']['net']);
        $this->assertSame(1, $data['sales']['voided']);
        $this->assertEquals('14.00', $data['collected']['Cash']);
        $this->assertEquals('7.00', $data['paid_out']['refund']);
        $this->assertSame('grocery', array_key_first($data['by_area']));
    }

    public function test_product_sales_shows_margin_only_to_financial_viewers(): void
    {
        $this->completedOrder('7.00');

        $viewer = User::factory()->create();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'viewer', 'guard_name' => 'web']);
        $role->givePermissionTo('reports.view');
        $viewer->assignRole('viewer');

        $manager = $this->actingAs($viewer)->getJson('/api/v1/reports/product-sales')->assertOk()->json('data.lines.0');
        $this->assertEquals(2, $manager['qty']);
        $this->assertEquals('7.00', $manager['revenue']);
        $this->assertArrayNotHasKey('margin', $manager);

        $admin = $this->actingAs($this->admin)->getJson('/api/v1/reports/product-sales')->assertOk()->json('data.lines.0');
        $this->assertEquals('4.00', $admin['cost']);
        $this->assertSame('3.00', $admin['margin']);
    }

    public function test_debt_aging_buckets_every_open_debt(): void
    {
        $customer = Customer::factory()->create(['credit_limit' => '100']);
        Debt::create(['customer_id' => $customer->id, 'original_amount' => '10', 'outstanding_amount' => '10', 'status' => 'open'])
            ->forceFill(['created_at' => now()->subDays(10)])->save();
        Debt::create(['customer_id' => $customer->id, 'original_amount' => '20', 'outstanding_amount' => '20', 'status' => 'open'])
            ->forceFill(['created_at' => now()->subDays(45)])->save();
        $customer->update(['debt_balance' => '30']);

        $row = $this->actingAs($this->accountant)->getJson('/api/v1/reports/debt-aging')->assertOk()->json('data.customers.0');
        $this->assertSame('10.00', $row['buckets']['0-30']);
        $this->assertSame('20.00', $row['buckets']['31-60']);
        $this->assertEquals('30.00', $row['total']);
    }

    public function test_stock_valuation_and_purchase_reports(): void
    {
        $supplier = Supplier::create(['name' => 'Probe Supp']);
        $purchase = $this->actingAs($this->admin)->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $this->cola->id, 'unit_id' => $this->cola->base_unit_id, 'quantity' => '10', 'unit_cost' => '2']],
        ])->json('data.id');
        $this->actingAs($this->admin)->postJson("/api/v1/purchases/{$purchase}/receive")->assertOk();

        $stock = $this->actingAs($this->accountant)->getJson('/api/v1/reports/stock-valuation')->assertOk()->json('data');
        $this->assertEquals('30.000', $stock['lines'][0]['quantity']);
        $this->assertEquals('60.00', $stock['total_value']);

        $line = $this->actingAs($this->accountant)->getJson('/api/v1/reports/purchases')->assertOk()->json('data.lines.0');
        $this->assertSame('Probe Supp', $line['supplier']);
        $this->assertEquals('20.00', $line['owed']);
    }

    public function test_stock_movements_report_lists_ins_and_outs(): void
    {
        $this->completedOrder('7.00');

        $data = $this->actingAs($this->accountant)->getJson('/api/v1/reports/stock-movements')->assertOk()->json('data');
        $types = array_column($data['lines'], 'type');

        $this->assertContains('sale', $types);
        $this->assertContains('opening', $types);
        $this->assertEquals('-2.000', $data['out']);
        $this->assertEquals('20.000', $data['in']);

        $filtered = $this->actingAs($this->accountant)->getJson("/api/v1/reports/stock-movements?product_id={$this->cola->id}")->assertOk()->json('data.lines');
        $this->assertNotEmpty($filtered);
    }

    public function test_customer_statement_shows_opening_rows_and_closing(): void
    {
        $customer = Customer::factory()->create(['credit_limit' => '500']);
        $debt = Debt::create(['customer_id' => $customer->id, 'original_amount' => '50', 'outstanding_amount' => '50', 'status' => 'open']);
        $debt->transactions()->create(['customer_id' => $customer->id, 'type' => 'charge', 'amount' => '50', 'balance_after' => '50', 'user_id' => $this->admin->id]);
        $debt->transactions()->create(['customer_id' => $customer->id, 'type' => 'repayment', 'amount' => '-20', 'balance_after' => '30', 'user_id' => $this->admin->id]);

        $data = $this->actingAs($this->accountant)->getJson("/api/v1/reports/customer-statement?customer_id={$customer->id}")->assertOk()->json('data');

        $this->assertSame('0.00', $data['opening']);
        $this->assertCount(2, $data['rows']);
        $this->assertSame('30.00', $data['closing']);
        $this->assertSame('repayment', $data['rows'][1]['type']);

        $this->actingAs($this->cashier)->getJson("/api/v1/reports/customer-statement?customer_id={$customer->id}")->assertForbidden();
    }

    public function test_supplier_payments_lists_out_payments(): void
    {
        $supplier = Supplier::create(['name' => 'Probe Supp']);
        $purchase = $this->actingAs($this->admin)->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $this->cola->id, 'unit_id' => $this->cola->base_unit_id, 'quantity' => '5', 'unit_cost' => '2']],
        ])->json('data.id');
        $this->actingAs($this->admin)->postJson("/api/v1/purchases/{$purchase}/receive")->assertOk();
        $this->actingAs($this->admin)->postJson("/api/v1/purchases/{$purchase}/payments", [
            'amount' => '10', 'payment_method_id' => PaymentMethod::first()->id, 'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated();

        $row = $this->actingAs($this->accountant)->getJson('/api/v1/reports/supplier-payments')->assertOk()->json('data.lines.0');
        $this->assertSame('Probe Supp', $row['supplier']);
        $this->assertSame('out', $row['direction']);
        $this->assertSame('10.00', $row['amount']);
    }

    public function test_csv_export_needs_the_export_permission(): void
    {
        $viewer = User::factory()->create();
        $role = \Spatie\Permission\Models\Role::create(['name' => 'viewer2', 'guard_name' => 'web']);
        $role->givePermissionTo('reports.view');
        $viewer->assignRole('viewer2');

        $this->actingAs($this->viewer ?? $viewer)->getJson('/api/v1/reports/daily-sales?export=1')->assertForbidden();
        $this->actingAs($viewer)->getJson('/api/v1/reports/product-sales?export=1')->assertForbidden();

        $response = $this->actingAs($this->admin)->get('/api/v1/reports/stock-valuation?export=1');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));
        $this->assertStringContainsString('product,sku,type,quantity', $response->streamedContent());
    }

    public function test_reports_export_as_pdf(): void
    {
        $this->completedOrder('7.00');

        foreach (['daily-sales', 'product-sales', 'stock-movements'] as $report) {
            $response = $this->actingAs($this->admin)->get("/api/v1/reports/{$report}?export=1&format=pdf");

            $response->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $response->streamedContent());
        }

        $this->actingAs($this->cashier)->getJson('/api/v1/reports/daily-sales?export=1&format=pdf')->assertForbidden();
    }

    public function test_daily_sales_counts_an_order_on_the_day_it_was_paid(): void
    {
        $order = $this->completedOrder('7.00');
        $order->forceFill([
            'created_at' => now('Asia/Kuala_Lumpur')->subDay()->utc(),
            'completed_at' => now(),
        ])->save();

        $today = $this->actingAs($this->accountant)->getJson('/api/v1/reports/daily-sales')->assertOk()->json('data.sales');
        $yesterday = $this->actingAs($this->accountant)
            ->getJson('/api/v1/reports/daily-sales?date='.now('Asia/Kuala_Lumpur')->subDay()->toDateString())
            ->assertOk()->json('data.sales');

        $this->assertSame(1, $today['orders']);
        $this->assertSame('7.00', $today['net']);
        $this->assertSame(0, $yesterday['orders']);
    }

    public function test_purchase_report_ignores_drafts(): void
    {
        $supplier = Supplier::create(['name' => 'Draft Supp']);
        $this->actingAs($this->admin)->postJson('/api/v1/purchases', [
            'supplier_id' => $supplier->id,
            'items' => [['product_id' => $this->cola->id, 'unit_id' => $this->cola->base_unit_id, 'quantity' => '10', 'unit_cost' => '2']],
        ])->assertCreated();

        $data = $this->actingAs($this->accountant)->getJson('/api/v1/reports/purchases')->assertOk()->json('data');

        $this->assertSame([], $data['lines']);
        $this->assertSame('0.00', $data['total']);
    }

    public function test_audit_logs_need_the_audit_permission(): void
    {
        $this->actingAs($this->manager)->getJson('/api/v1/audit-logs')->assertForbidden();
        $logs = $this->actingAs($this->accountant)->getJson('/api/v1/audit-logs')->assertOk()->json('data.data');

        $this->assertNotEmpty($logs);
        $this->assertArrayHasKey('user', $logs[0]);
        $this->actingAs($this->accountant)->getJson("/api/v1/audit-logs?user_id={$this->admin->id}")->assertOk();
    }

    private function completedOrder(string $paid): Order
    {
        $id = $this->actingAs($this->cashier)->postJson('/api/v1/orders', [
            'business_area' => 'grocery', 'order_type' => 'retail', 'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $this->cola->id, 'unit_id' => $this->cola->base_unit_id, 'quantity' => '2']],
        ])->assertSuccessful()->json('data.id');

        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$id}/complete", [
            'credit_amount' => '0',
            'payments' => [['payment_method_id' => PaymentMethod::first()->id, 'amount' => $paid]],
        ])->assertOk();

        return Order::findOrFail($id);
    }
}
