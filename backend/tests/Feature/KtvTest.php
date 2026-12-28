<?php

namespace Tests\Feature;

use App\Enums\LineType;
use App\Enums\Role;
use App\Models\Companion;
use App\Models\KtvRoom;
use App\Models\KtvSession;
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
}
