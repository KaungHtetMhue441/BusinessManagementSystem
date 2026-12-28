<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Customer;
use App\Models\KtvRoom;
use App\Models\Order;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use ReflectionClass;
use ReflectionNamedType;
use Tests\TestCase;

class SchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_model_relationship_matches_the_schema(): void
    {
        $checked = 0;

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            foreach ((new ReflectionClass($class))->getMethods() as $method) {
                $type = $method->getReturnType();

                if ($method->class !== $class || ! $type instanceof ReflectionNamedType
                    || ! is_a($type->getName(), Relation::class, true) || $type->getName() === MorphTo::class) {
                    continue;
                }

                $class::query()->has($method->name)->count();
                $checked++;
            }
        }

        $this->assertGreaterThan(70, $checked);
    }

    public function test_seeders_can_run_twice_without_duplicates(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseCount('roles', count(Role::cases()));
        $this->assertSame(4, PaymentMethod::count());
        $this->assertSame(10, Unit::count());
        $this->assertDatabaseCount('users', 0);
    }

    public function test_an_order_can_have_only_one_ktv_session(): void
    {
        $order = Order::factory()->create();
        $order->ktvSession()->create(['started_at' => now()]);

        $this->expectException(UniqueConstraintViolationException::class);

        $order->ktvSession()->create(['started_at' => now()]);
    }

    public function test_a_room_stay_can_be_charged_only_once_unless_the_charge_is_voided(): void
    {
        $order = Order::factory()->create();
        $room = KtvRoom::create(['name' => 'A1', 'hourly_rate' => 10]);
        $stay = $order->ktvSession()->create(['started_at' => now()])
            ->rooms()->create(['ktv_room_id' => $room->id, 'hourly_rate' => 10, 'started_at' => now()]);
        $charge = [
            'line_type' => 'room_charge', 'description' => 'Room A1', 'quantity' => 1,
            'unit_price' => 10, 'line_total' => 10, 'ktv_session_room_id' => $stay->id,
        ];

        $order->items()->create($charge)->update(['voided_at' => now()]);
        $order->items()->create($charge);

        $this->expectException(UniqueConstraintViolationException::class);

        $order->items()->create($charge);
    }

    public function test_a_room_cannot_have_two_open_stays(): void
    {
        $room = KtvRoom::create(['name' => 'A1', 'hourly_rate' => 10]);
        $open = fn () => Order::factory()->create()->ktvSession()->create(['started_at' => now()])
            ->rooms()->create(['ktv_room_id' => $room->id, 'hourly_rate' => 10, 'started_at' => now()]);
        $open();

        $this->expectException(UniqueConstraintViolationException::class);

        $open();
    }

    public function test_history_keeps_resolving_soft_deleted_records(): void
    {
        $customer = Customer::factory()->create();
        $order = Order::factory()->create(['customer_id' => $customer->id]);
        $product = Product::factory()->create();

        $customer->delete();

        $this->assertTrue($order->customer->is($customer));
        $this->assertSame('0.00', $product->refresh()->selling_price);
    }

    public function test_append_only_records_cannot_be_changed(): void
    {
        $log = User::factory()->create()->auditLogs()->create([
            'action' => 'created', 'auditable_type' => User::class, 'auditable_id' => 1,
        ]);

        $this->expectException(LogicException::class);

        $log->update(['action' => 'changed']);
    }
}
