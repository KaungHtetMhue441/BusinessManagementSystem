<?php

namespace App\Models;

use Database\Factories\RestaurantTableFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['label', 'seats', 'is_active'])]
class RestaurantTable extends Model
{
    /** @use HasFactory<RestaurantTableFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return ['seats' => 'integer', 'is_active' => 'boolean'];
    }

    /**
     * The open order currently sitting at this table (generated column open_table_id).
     */
    public function openOrder(): HasOne
    {
        return $this->hasOne(Order::class, 'open_table_id');
    }
}
