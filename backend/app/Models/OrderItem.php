<?php

namespace App\Models;

use App\Enums\LineType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['order_id', 'product_id', 'line_type', 'description', 'unit_id', 'factor', 'quantity', 'unit_price', 'unit_cost', 'line_total', 'ktv_session_room_id', 'ktv_companion_entry_id', 'voided_at'])]
class OrderItem extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'line_type' => LineType::class,
            'factor' => 'decimal:3',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:4',
            'line_total' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function sessionRoom(): BelongsTo
    {
        return $this->belongsTo(KtvSessionRoom::class, 'ktv_session_room_id');
    }

    public function companionEntry(): BelongsTo
    {
        return $this->belongsTo(KtvCompanionEntry::class, 'ktv_companion_entry_id');
    }

    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
