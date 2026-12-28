<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category_id' => Category::factory(),
            'base_unit_id' => Unit::factory(),
            'sku' => fake()->unique()->bothify('SKU-#####'),
            'name' => fake()->word(),
            'type' => 'goods',
        ];
    }
}
