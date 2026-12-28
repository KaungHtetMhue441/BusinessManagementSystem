<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\StockUsage;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;

/**
 * Manual raw-material usage and stock corrections. Repeating an idempotency key returns the first document.
 */
class StockDocumentService
{
    public function __construct(private InventoryService $inventory, private DocumentNumberService $numbers, private AccessGuard $access) {}

    /**
     * @param  array{business_area: string, note?: string|null, idempotency_key: string, items: array<int, array{product_id: int, quantity: mixed}>}  $data
     */
    public function recordUsage(User $actor, array $data): StockUsage
    {
        return DB::transaction(function () use ($actor, $data): StockUsage {
            if ($existing = StockUsage::where('idempotency_key', $data['idempotency_key'])->first()) {
                return $existing;
            }

            $usage = StockUsage::create([
                'number' => $this->number('usage', 'USE'),
                'business_area' => $data['business_area'],
                'note' => $data['note'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'user_id' => $actor->id,
            ]);

            foreach (collect($data['items'])->sortBy('product_id') as $line) {
                $item = $usage->items()->create($line);
                $this->inventory->move($actor, Product::findOrFail($line['product_id']), bcsub('0', (string) $line['quantity'], 3),
                    StockMovementType::ManualUsage, ['stock_usage_item_id' => $item->id]);
            }

            return $usage;
        }, 3);
    }

    /**
     * @param  array{reason: string, idempotency_key: string, items: array<int, array{product_id: int, quantity_change: mixed, unit_cost?: mixed}>}  $data
     */
    public function adjust(User $actor, array $data): StockAdjustment
    {
        return DB::transaction(function () use ($actor, $data): StockAdjustment {
            if ($existing = StockAdjustment::where('idempotency_key', $data['idempotency_key'])->first()) {
                return $existing;
            }

            $adjustment = StockAdjustment::create([
                'number' => $this->number('adjustment', 'ADJ'),
                'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'],
                'user_id' => $actor->id,
            ]);

            foreach (collect($data['items'])->sortBy('product_id') as $line) {
                $product = Product::findOrFail($line['product_id']);
                $quantity = (string) $line['quantity_change'];
                $unitCost = isset($line['unit_cost']) && bccomp($quantity, '0', 3) > 0 ? (string) $line['unit_cost'] : null;
                $item = $adjustment->items()->create([...$line, 'unit_cost' => $unitCost]);
                $type = bccomp($quantity, '0', 3) > 0 && ! StockMovement::where('product_id', $product->id)->exists()
                    ? StockMovementType::Opening : StockMovementType::Adjustment;

                $this->inventory->move($actor, $product, $quantity, $type, ['stock_adjustment_item_id' => $item->id],
                    $unitCost === null ? null : Decimal::multiply($quantity, $unitCost, 2));
            }

            $this->access->audit($actor, $adjustment, 'stock.adjusted', new: ['reason' => $data['reason'], 'items' => $data['items']]);

            return $adjustment;
        }, 3);
    }

    private function number(string $type, string $prefix): string
    {
        $day = now('Asia/Kuala_Lumpur')->format('Ymd');

        return sprintf('%s-%s-%04d', $prefix, $day, $this->numbers->next($type, $day));
    }
}
