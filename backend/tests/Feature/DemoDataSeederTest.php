<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\Role;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_data_is_consistent_dated_in_the_past_and_seeded_once(): void
    {
        $this->seed(DatabaseSeeder::class);
        User::factory()->create()->assignRole(Role::SuperAdmin);

        $this->seed(DemoDataSeeder::class);
        $count = Order::count();
        $this->seed(DemoDataSeeder::class);

        $this->assertSame($count, Order::count());
        $this->assertGreaterThan(100, $count);
        $this->assertFalse(Order::where('created_at', '>', now())->exists());
        $this->assertFalse(Payment::where('paid_at', '>', now())->exists());

        foreach (Order::where('status', OrderStatus::Completed)->get() as $order) {
            $this->assertSame($order->total, bcadd($order->paid_amount, $order->credit_amount, 2), $order->number);
        }
    }
}
