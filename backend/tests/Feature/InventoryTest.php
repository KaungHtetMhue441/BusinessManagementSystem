<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\PurchaseItem;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->manager = $this->userWith(Role::Manager);
    }

    public function test_menu_items_do_not_track_stock_and_price_changes_are_recorded(): void
    {
        $id = $this->actingAs($this->manager)->postJson('/api/v1/products', $this->productData(['type' => 'menu_item', 'selling_price' => '12.50']))
            ->assertCreated()->assertJsonPath('data.track_stock', false)->json('data.id');
        $this->actingAs($this->manager)->putJson("/api/v1/products/{$id}", $this->productData(['type' => 'menu_item', 'selling_price' => '13']))
            ->assertOk();

        $this->actingAs($this->manager)->getJson("/api/v1/products/{$id}/prices")
            ->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.price', '13.0000');
    }

    public function test_a_draft_does_not_move_stock_and_receiving_happens_once_at_average_cost(): void
    {
        $case = Unit::where('name', 'case')->first();
        $product = $this->product(['units' => [['unit_id' => $case->id, 'factor' => '24', 'selling_price' => null]]]);

        $first = $this->draft($product, $case->id, '2', '48');
        $this->assertDatabaseCount('stock_movements', 0);

        $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$first}/receive")->assertOk();
        $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$first}/receive")->assertJsonValidationErrorFor('purchase');
        $this->assertStock($product, '48.000', '2.0000', '96.00');

        $second = $this->draft($product, $product->base_unit_id, '12', '3');
        $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$second}/receive")->assertOk();

        $this->assertStock($product, '60.000', '2.2000', '132.00');
        $this->assertDatabaseCount('stock_movements', 2);
        $this->assertDatabaseHas('product_price_histories', ['price_type' => 'purchase', 'unit_id' => $case->id]);
    }

    public function test_usage_and_adjustments_keep_value_consistent_and_stock_never_goes_negative(): void
    {
        $product = $this->product(['type' => 'raw_material']);
        $this->adjust($product, '3', '3.3333')->assertCreated();
        $this->assertStock($product, '3.000', '3.3333', '10.00');

        $key = (string) Str::uuid();
        $this->use($product, '1', $key)->assertCreated();
        $this->use($product, '1', $key)->assertCreated();
        $this->assertStock($product, '2.000', '3.3333', '6.67');

        $this->use($product, '2.001')->assertJsonValidationErrorFor('items');
        $this->use($product, '2')->assertCreated();
        $this->assertStock($product, '0.000', '3.3333', '0.00');
        $this->assertSame(['opening', 'manual_usage', 'manual_usage'], $product->stockMovements()->orderBy('id')->get()->pluck('type.value')->all());
    }

    public function test_permissions_protect_cost_and_stock_changes(): void
    {
        $product = $this->product();
        $cashier = $this->userWith(Role::Cashier);
        $staff = $this->userWith(Role::Staff);

        $this->actingAs($cashier)->getJson('/api/v1/products')->assertOk()->assertJsonMissingPath('data.0.stock');
        $this->actingAs($cashier)->postJson('/api/v1/products', $this->productData())->assertForbidden();
        $this->actingAs($cashier)->getJson("/api/v1/products/{$product->id}/movements")->assertForbidden();
        $this->actingAs($staff)->postJson('/api/v1/stock-adjustments', [])->assertForbidden();
        $this->actingAs($staff)->getJson('/api/v1/purchases')->assertForbidden();
    }

    public function test_a_product_with_stock_cannot_be_archived_or_change_type(): void
    {
        $admin = $this->userWith(Role::Admin);
        $product = $this->product();
        $this->adjust($product, '5', '1')->assertCreated();

        $this->actingAs($admin)->deleteJson("/api/v1/products/{$product->id}")->assertJsonValidationErrorFor('product');
        $this->actingAs($admin)->putJson("/api/v1/products/{$product->id}", $this->productData(['sku' => $product->sku, 'type' => 'menu_item']))
            ->assertJsonValidationErrorFor('type');

        $this->adjust($product, '-5')->assertCreated();
        $this->actingAs($admin)->deleteJson("/api/v1/products/{$product->id}")->assertNoContent();
        $this->assertSoftDeleted($product);
    }

    public function test_a_supplier_return_takes_stock_out_and_lowers_what_is_owed(): void
    {
        $case = Unit::where('name', 'case')->first();
        $product = $this->product(['units' => [['unit_id' => $case->id, 'factor' => '24', 'selling_price' => null]]]);
        $purchase = $this->draft($product, $case->id, '2', '48');
        $this->sendBack($purchase, '1')->assertJsonValidationErrorFor('purchase');
        $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$purchase}/receive")->assertOk();
        $key = (string) Str::uuid();

        $this->sendBack($purchase, '1', $key)->assertOk()->assertJsonPath('data.returned_total', '48.00')->assertJsonPath('data.items.0.returned_quantity', '1.000');
        $this->sendBack($purchase, '1', $key)->assertOk();

        $this->assertStock($product, '24.000', '2.0000', '48.00');
        $this->assertDatabaseCount('purchase_returns', 1);
        $this->assertDatabaseHas('stock_movements', ['type' => 'purchase_return']);
        $this->sendBack($purchase, '1.001')->assertJsonValidationErrorFor('items.0.quantity');
        $this->pay($purchase, '48.01')->assertJsonValidationErrorFor('amount');
        $this->pay($purchase, '48')->assertSuccessful();
        $this->assertDatabaseHas('purchases', ['id' => $purchase, 'payment_status' => 'paid']);
        $this->sendBack($purchase, '1')->assertJsonValidationErrorFor('items');
        $this->assertStock($product, '24.000', '2.0000', '48.00');
    }

    public function test_a_return_cannot_take_more_than_is_in_stock_or_be_made_by_a_cashier(): void
    {
        $product = $this->product();
        $purchase = $this->draft($product, $product->base_unit_id, '5', '1');
        $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$purchase}/receive")->assertOk();
        $this->adjust($product, '-3')->assertCreated();

        $this->sendBack($purchase, '3')->assertJsonValidationErrorFor('items');
        $this->assertDatabaseCount('purchase_returns', 0);
        $this->actingAs($this->userWith(Role::Cashier))->postJson("/api/v1/purchases/{$purchase}/returns", [])->assertForbidden();
    }

    private function sendBack(int $purchase, string $quantity, ?string $key = null)
    {
        return $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$purchase}/returns", [
            'reason' => 'damaged', 'idempotency_key' => $key ?? (string) Str::uuid(),
            'items' => [['purchase_item_id' => PurchaseItem::where('purchase_id', $purchase)->value('id'), 'quantity' => $quantity]],
        ]);
    }

    private function pay(int $purchase, string $amount)
    {
        return $this->actingAs($this->manager)->postJson("/api/v1/purchases/{$purchase}/payments", [
            'amount' => $amount, 'payment_method_id' => PaymentMethod::value('id'), 'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    public function test_categories_and_suppliers_can_be_renamed(): void
    {
        $category = Category::factory()->create();
        $supplier = $this->actingAs($this->manager)->postJson('/api/v1/suppliers', ['name' => 'Old'])->assertCreated()->json('data.id');

        $this->actingAs($this->manager)->putJson("/api/v1/categories/{$category->id}", ['name' => 'Drinks', 'business_area' => 'grocery'])
            ->assertOk()->assertJsonPath('data.name', 'Drinks');
        $this->actingAs($this->manager)->putJson("/api/v1/suppliers/{$supplier}", ['name' => 'New', 'phone' => '012'])
            ->assertOk()->assertJsonPath('data.name', 'New');
        $this->actingAs($this->userWith(Role::Cashier))->putJson("/api/v1/suppliers/{$supplier}", ['name' => 'X'])->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function productData(array $overrides = []): array
    {
        return [
            'name' => 'Cola', 'sku' => 'COLA', 'barcode' => null, 'type' => 'goods', 'selling_price' => '3.00', 'is_active' => true, 'units' => [],
            'category_id' => (Category::first() ?? Category::factory()->create())->id,
            'base_unit_id' => Unit::where('name', 'can')->value('id'),
            ...$overrides,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function product(array $overrides = []): Product
    {
        $id = $this->actingAs($this->manager)->postJson('/api/v1/products', $this->productData($overrides))->assertCreated()->json('data.id');

        return Product::findOrFail($id);
    }

    private function draft(Product $product, int $unitId, string $quantity, string $cost): int
    {
        return $this->actingAs($this->manager)->postJson('/api/v1/purchases', [
            'supplier_id' => null,
            'items' => [['product_id' => $product->id, 'unit_id' => $unitId, 'quantity' => $quantity, 'unit_cost' => $cost]],
        ])->assertCreated()->json('data.id');
    }

    private function adjust(Product $product, string $change, ?string $cost = null)
    {
        return $this->actingAs($this->manager)->postJson('/api/v1/stock-adjustments', [
            'reason' => 'count', 'idempotency_key' => (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity_change' => $change, 'unit_cost' => $cost]],
        ]);
    }

    private function use(Product $product, string $quantity, ?string $key = null)
    {
        return $this->actingAs($this->manager)->postJson('/api/v1/stock-usages', [
            'business_area' => 'restaurant', 'idempotency_key' => $key ?? (string) Str::uuid(),
            'items' => [['product_id' => $product->id, 'quantity' => $quantity]],
        ]);
    }

    private function assertStock(Product $product, string $quantity, string $average, string $value): void
    {
        $balance = $product->inventoryBalance()->firstOrFail();

        $this->assertSame([$quantity, $average, $value], [$balance->quantity, $balance->average_cost, $balance->total_value]);
    }

    private function userWith(Role $role): User
    {
        return User::factory()->create()->assignRole($role->value);
    }
}
