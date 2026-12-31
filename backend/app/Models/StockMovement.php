<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Models\Concerns\AppendOnly;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'type', 'quantity', 'unit_cost', 'total_cost', 'quantity_after', 'average_cost_after', 'purchase_item_id', 'order_item_id', 'stock_usage_item_id', 'stock_adjustment_item_id', 'purchase_return_item_id', 'user_id'])]
class StockMovement extends Model
{
    use AppendOnly;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'decimal:3',
            'unit_cost' => 'decimal:4',
            'total_cost' => 'decimal:2',
            'quantity_after' => 'decimal:3',
            'average_cost_after' => 'decimal:4',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function purchaseItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseItem::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function stockUsageItem(): BelongsTo
    {
        return $this->belongsTo(StockUsageItem::class);
    }

    public function stockAdjustmentItem(): BelongsTo
    {
        return $this->belongsTo(StockAdjustmentItem::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
