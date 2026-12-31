<?php

namespace App\Models;

use Database\Factories\RestaurantTableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['label', 'seats', 'is_active'])]
class RestaurantTable extends Model
{
    /** @use HasFactory<RestaurantTableFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['seats' => 'integer', 'is_active' => 'boolean'];
    }

    /** Open dine-in orders currently assigned to this table. */
    public function openOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'restaurant_table_id')->where('status', 'open')->latest('id');
    }
}
