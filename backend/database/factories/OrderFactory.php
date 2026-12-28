<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'number' => fake()->unique()->bothify('ORD-######'),
            'business_area' => 'ktv',
            'order_type' => 'ktv_session',
            'idempotency_key' => fake()->uuid(),
            'created_by' => User::factory(),
        ];
    }
}
