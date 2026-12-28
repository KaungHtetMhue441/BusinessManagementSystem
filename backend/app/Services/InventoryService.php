<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only writer of stock. Call inside a transaction, and move products in ascending id order
 * to avoid deadlocks. Quantities are in the product's base unit.
 */
class InventoryService
{
    /**
     * @param  array<string, int>  $source  The line that caused the movement, e.g. ['purchase_item_id' => 1].
     * @param  string|null  $incomingValue  Total cost of stock coming in. Defaults to the average cost.
     */
    public function move(User $actor, Product $product, string $quantity, StockMovementType $type, array $source, ?string $incomingValue = null): StockMovement
    {
        if (! $product->track_stock) {
            throw ValidationException::withMessages(['items' => "{$product->name} does not track stock."]);
        }

        // A voided sale must be able to return stock of a product archived since.
        if ($product->trashed() && $type !== StockMovementType::SaleReturn) {
            throw ValidationException::withMessages(['items' => "{$product->name} is archived."]);
        }

        $balance = $this->lockBalance($product);
        $after = bcadd($balance->quantity, $quantity, 3);

        if (bccomp($after, '0', 3) < 0) {
            throw ValidationException::withMessages([
                'items' => "Not enough {$product->name}: ".bcadd($balance->quantity, '0', 3).' in stock.',
            ]);
        }

        $average = $balance->average_cost;

        if (bccomp($quantity, '0', 3) > 0) {
            $moved = $incomingValue ?? Decimal::multiply($quantity, $average, 2);
            $value = bcadd($balance->total_value, $moved, 2);
            $average = Decimal::divide($value, $after, 4);
        } else {
            $cost = Decimal::multiply(bcsub('0', $quantity, 3), $average, 2);

            // Empty stock carries no value, and rounding must never leave a negative one.
            if (bccomp($after, '0', 3) === 0 || bccomp($cost, $balance->total_value, 2) > 0) {
                $cost = $balance->total_value;
            }

            $moved = bcsub('0', $cost, 2);
            $value = bcsub($balance->total_value, $cost, 2);
        }

        $balance->update(['quantity' => $after, 'average_cost' => $average, 'total_value' => $value]);

        return StockMovement::create([
            ...$source,
            'product_id' => $product->id,
            'type' => $type,
            'quantity' => $quantity,
            'unit_cost' => Decimal::divide($moved, $quantity, 4),
            'total_cost' => $moved,
            'quantity_after' => $after,
            'average_cost_after' => $average,
            'user_id' => $actor->id,
        ]);
    }

    public function lockBalance(Product $product): InventoryBalance
    {
        // Creating the row first avoids two transactions gap-locking the same missing row.
        DB::table('inventory_balances')->insertOrIgnore(['product_id' => $product->id, 'created_at' => now(), 'updated_at' => now()]);

        return InventoryBalance::where('product_id', $product->id)->lockForUpdate()->firstOrFail();
    }
}
