<?php

namespace Tests\Feature;

use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Enums\RoomStatus;
use App\Models\Companion;
use App\Models\KtvRoom;
use App\Models\KtvSession;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KtvTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $cashier;

    private KtvRoom $room;

    private Companion $girl;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        $this->admin = User::factory()->create();
        $this->admin->assignRole(Role::Admin);
        $this->cashier = User::factory()->create();
        $this->cashier->assignRole(Role::Cashier);
        $this->room = KtvRoom::create(['name' => 'VIP-1', 'hourly_rate' => '60.00']);
        $this->girl = Companion::create(['name' => 'Susi', 'hourly_rate' => '30.00']);
    }

    public function test_room_board_and_opening_a_session(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated();
        $this->assertSame('occupied', $this->room->fresh()->status->value);

        $board = $this->actingAs($this->cashier)->getJson('/api/v1/ktv/rooms')->assertOk()->json('data.0');
        $this->assertSame($this->room->id, $board['id']);
        $this->assertNotNull($board['open_session']);
        $this->assertNotNull($board['open_session']['order_number']);

        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])
            ->assertJsonValidationErrorFor('ktv_room_id');
    }

    public function test_closing_bills_room_time_and_companions_on_the_order(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        KtvSession::find($session['id'])->rooms()->first()->update(['started_at' => now()->subMinutes(95)->addSeconds(10)]);

        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '2'])
            ->assertCreated()->assertJsonPath('data.amount', '60.00');

        $order = $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/close")->assertOk()->json('data');

        $this->assertSame('available', $this->room->fresh()->status->value);
        $this->assertSame('155.00', $order['subtotal']); // 95 min @ 60/h = 95.00 + companion 60.00
        $this->assertContains('room_charge', array_column($order['items'], 'line_type'));
        $this->assertContains('companion', array_column($order['items'], 'line_type'));

        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$order['id']}/complete", [
            'credit_amount' => '0.00',
            'payments' => [['payment_method_id' => PaymentMethod::value('id'), 'amount' => '155.00']],
        ])->assertOk()->assertJsonPath('data.payment_status', 'paid');
    }

    public function test_companion_charges_can_be_voided_while_open(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        $entry = $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '1'])->assertCreated()->json('data');

        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/companion-entries/{$entry['id']}/void")->assertOk();

        $order = KtvSession::find($session['id'])->order;
        $this->assertSame('0.00', $order->fresh()->subtotal);
        $this->assertTrue($order->items()->firstWhere('line_type', LineType::Companion)->voided_at !== null);
    }

    public function test_room_switch_bills_the_first_room(): void
    {
        $other = KtvRoom::create(['name' => 'VIP-2', 'hourly_rate' => '80.00']);
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        KtvSession::find($session['id'])->rooms()->first()->update(['started_at' => now()->subMinutes(30)->addSeconds(10)]);

        $next = $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/switch-room", ['ktv_room_id' => $other->id])->assertOk()->json('data');

        $this->assertSame(30, $next['rooms'][0]['billed_minutes']);
        $this->assertSame('VIP-2', $next['rooms'][1]['room']);
        $this->assertSame('available', $this->room->fresh()->status->value);
        $this->assertSame('occupied', $other->fresh()->status->value);
    }

    public function test_cancelling_the_order_frees_the_room_without_charging(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');

        $this->actingAs($this->admin)->postJson("/api/v1/orders/{$session['order_id']}/cancel")->assertOk();

        $this->assertSame('cancelled', KtvSession::find($session['id'])->status->value);
        $this->assertSame('available', $this->room->fresh()->status->value);
        $this->assertSame(0, KtvSession::find($session['id'])->order->items()->whereNull('voided_at')->count());
    }

    public function test_only_managers_change_rooms_and_companions(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/rooms', ['name' => 'X', 'hourly_rate' => '10'])->assertForbidden();
        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/companions', ['name' => 'X', 'hourly_rate' => '10'])->assertForbidden();

        $this->actingAs($this->admin)->postJson('/api/v1/ktv/rooms', ['name' => 'STD-1', 'hourly_rate' => '40.00'])->assertCreated();
        $this->actingAs($this->admin)->postJson('/api/v1/ktv/companions', ['name' => 'Nana', 'hourly_rate' => '25.00'])->assertCreated();
    }

    public function test_food_and_drink_can_be_added_to_a_ktv_order(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');

        $product = Product::factory()->create(['selling_price' => '5.00']);
        $this->actingAs($this->cashier)->putJson("/api/v1/orders/{$session['order_id']}", [
            'business_area' => 'ktv',
            'order_type' => 'ktv_session',
            'items' => [['product_id' => $product->id, 'unit_id' => $product->base_unit_id, 'quantity' => '2']],
        ])->assertOk()->assertJsonPath('data.subtotal', '10.00');

        $this->actingAs($this->cashier)->putJson("/api/v1/orders/{$session['order_id']}", [
            'business_area' => 'restaurant',
            'order_type' => 'retail',
            'items' => [['product_id' => $product->id, 'unit_id' => $product->base_unit_id, 'quantity' => '1']],
        ])->assertJsonValidationErrorFor('business_area');
    }

    public function test_payment_is_refused_until_the_session_is_closed(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '1'])->assertCreated();

        $this->actingAs($this->cashier)->postJson("/api/v1/orders/{$session['order_id']}/complete", [
            'credit_amount' => '0.00',
            'payments' => [['payment_method_id' => PaymentMethod::value('id'), 'amount' => '30.00']],
        ])->assertJsonValidationErrorFor('order');

        $this->assertDatabaseHas('orders', ['id' => $session['order_id'], 'status' => 'open']);
        $this->assertDatabaseCount('payments', 0);
        $this->actingAs($this->cashier)->getJson("/api/v1/orders/{$session['order_id']}")->assertJsonPath('data.ktv_session_open', true);
    }

    public function test_a_session_left_open_on_a_paid_order_never_changes_the_bill(): void
    {
        $other = KtvRoom::create(['name' => 'VIP-2', 'hourly_rate' => '80.00']);
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        Order::whereKey($session['order_id'])->update(['status' => OrderStatus::Completed]);

        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '1'])
            ->assertJsonValidationErrorFor('session');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/switch-room", ['ktv_room_id' => $other->id])
            ->assertJsonValidationErrorFor('session');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/close")->assertOk()->assertJsonPath('data.total', '0.00');

        $this->assertSame('available', $this->room->fresh()->status->value);
        $this->assertDatabaseCount('order_items', 0);
    }

    public function test_the_status_of_a_room_in_use_cannot_be_changed(): void
    {
        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated();

        $this->actingAs($this->admin)->putJson("/api/v1/ktv/rooms/{$this->room->id}", ['name' => 'VIP-1', 'hourly_rate' => '70.00', 'status' => 'available'])
            ->assertJsonValidationErrorFor('status');
        $this->actingAs($this->admin)->putJson("/api/v1/ktv/rooms/{$this->room->id}", ['name' => 'VIP-1', 'hourly_rate' => '70.00'])->assertOk();

        $this->assertSame('occupied', $this->room->fresh()->status->value);
        $this->assertSame('70.00', $this->room->fresh()->hourly_rate);
    }

    public function test_a_room_cannot_be_marked_occupied_by_hand(): void
    {
        $this->actingAs($this->admin)->putJson("/api/v1/ktv/rooms/{$this->room->id}", ['name' => 'VIP-1', 'hourly_rate' => '60.00', 'status' => 'occupied'])
            ->assertJsonValidationErrorFor('status');
    }

    public function test_voiding_a_companion_cannot_leave_a_discount_larger_than_the_bill(): void
    {
        $product = Product::factory()->create(['selling_price' => '10.00', 'type' => 'menu_item', 'track_stock' => false]);
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '1'])->assertCreated();
        $this->actingAs($this->admin)->putJson("/api/v1/orders/{$session['order_id']}", [
            'business_area' => 'ktv',
            'order_type' => 'ktv_session',
            'discount' => '25.00',
            'items' => [['product_id' => $product->id, 'unit_id' => $product->base_unit_id, 'quantity' => '1']],
        ])->assertOk();

        $entryId = KtvSession::find($session['id'])->companionEntries()->value('id');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/companion-entries/{$entryId}/void")
            ->assertJsonValidationErrorFor('discount');

        $this->assertSame('40.00', KtvSession::find($session['id'])->order->fresh()->subtotal);
        $this->assertSame('15.00', KtvSession::find($session['id'])->order->fresh()->total);
    }

    public function test_a_companion_cannot_be_voided_after_the_session_is_closed(): void
    {
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated()->json('data');
        $entry = $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/companions", ['companion_id' => $this->girl->id, 'hours' => '1'])->assertCreated()->json('data');
        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/close")->assertOk();

        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/companion-entries/{$entry['id']}/void")
            ->assertJsonValidationErrorFor('entry');
        $this->assertNull(KtvSession::find($session['id'])->companionEntries()->first()->voided_at);
    }

    public function test_switching_into_a_room_with_a_running_session_is_refused(): void
    {
        $other = KtvRoom::create(['name' => 'VIP-2', 'hourly_rate' => '80.00']);
        $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $this->room->id])->assertCreated();
        $session = $this->actingAs($this->cashier)->postJson('/api/v1/ktv/sessions', ['ktv_room_id' => $other->id])->assertCreated()->json('data');
        $this->room->update(['status' => RoomStatus::Available]);

        $this->actingAs($this->cashier)->postJson("/api/v1/ktv/sessions/{$session['id']}/switch-room", ['ktv_room_id' => $this->room->id])
            ->assertJsonValidationErrorFor('ktv_room_id');
    }
}
