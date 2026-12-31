<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Category;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\RestaurantTable;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestaurantTableTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private Product $dish;

    private RestaurantTable $table;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole(Role::Cashier);
        $category = Category::factory()->create();
        $this->dish = Product::factory()->create([
            'category_id' => $category->id,
            'base_unit_id' => Unit::where('name', 'can')->value('id'),
            'selling_price' => '12.00',
            'type' => 'menu_item',
            'track_stock' => false,
        ]);
        $this->table = RestaurantTable::factory()->create(['label' => 'T-1']);
    }

    public function test_managers_create_and_edit_tables_but_operators_cannot(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/v1/restaurant/tables', ['label' => 'T-9', 'seats' => 4])->assertForbidden();

        $this->actingAs($this->admin)->postJson('/api/v1/restaurant/tables', ['label' => 'T-9', 'seats' => 4])->assertCreated();
        $id = RestaurantTable::where('label', 'T-9')->value('id');
        $this->putJson("/api/v1/restaurant/tables/{$id}", ['label' => 'T-10', 'seats' => 2])
            ->assertOk()->assertJsonPath('data.label', 'T-10');
    }

    public function test_dine_in_needs_a_table_and_a_busy_one_is_rejected(): void
    {
        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload(null))
            ->assertJsonValidationErrorFor('restaurant_table_id');

        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated();

        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertJsonValidationErrorFor('restaurant_table_id');
    }

    public function test_takeaway_does_not_occupy_a_restaurant_table(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/v1/orders', [
            'business_area' => 'restaurant',
            'order_type' => 'takeaway',
            'restaurant_table_id' => $this->table->id,
            'items' => [['product_id' => $this->dish->id, 'unit_id' => $this->dish->base_unit_id, 'quantity' => '1']],
            'idempotency_key' => (string) Str::uuid(),
        ])->assertCreated()->assertJsonPath('data.restaurant_table_id', null);

        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated();
    }

    public function test_the_table_is_free_again_after_checkout(): void
    {
        $order = $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated()->json('data');

        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order['id']}/complete", [
            'credit_amount' => '0.00',
            'payments' => [['payment_method_id' => PaymentMethod::value('id'), 'amount' => $order['total']]],
        ])->assertOk();

        $this->assertFalse($this->table->fresh()->openOrder()->exists());
        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated();
    }

    public function test_an_open_order_can_move_tables_and_inactive_tables_are_blocked(): void
    {
        $other = RestaurantTable::factory()->create(['label' => 'T-2']);
        $dead = RestaurantTable::factory()->create(['label' => 'T-3', 'is_active' => false]);

        $order = $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated()->json('data');

        $this->actingAs($this->cashier)->putJson("/api/v1/orders/{$order['id']}", $this->payload($other->id))->assertOk();
        $this->assertSame($other->id, Order::find($order['id'])->restaurant_table_id);
        $this->assertSame('T-2', Order::find($order['id'])->table_label);

        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated();
        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($dead->id))
            ->assertJsonValidationErrorFor('restaurant_table_id');
    }

    public function test_an_occupied_table_cannot_be_deactivated(): void
    {
        $this->actingAs($this->cashier)
            ->postJson('/api/v1/orders', $this->payload($this->table->id))
            ->assertCreated();

        $this->actingAs($this->admin)
            ->putJson("/api/v1/restaurant/tables/{$this->table->id}", ['label' => 'T-1', 'seats' => 4, 'is_active' => false])
            ->assertJsonValidationErrorFor('is_active');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(?int $tableId): array
    {
        return array_filter([
            'business_area' => 'restaurant',
            'order_type' => 'dine_in',
            'restaurant_table_id' => $tableId,
            'items' => [['product_id' => $this->dish->id, 'unit_id' => $this->dish->base_unit_id, 'quantity' => '1']],
            'idempotency_key' => (string) Str::uuid(),
        ], fn ($value) => $value !== null);
    }
}
