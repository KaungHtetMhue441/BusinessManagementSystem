<?php

namespace App\Services;

use App\Enums\PriceType;
use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\Purchase;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Drafts never touch stock. Only receiving does, exactly once.
 */
class PurchaseService
{
    public function __construct(private InventoryService $inventory, private DocumentNumberService $numbers, private AccessGuard $access) {}

    /**
     * Creates a draft, or replaces the lines of an existing one.
     *
     * @param  array{supplier_id?: int|null, items: array<int, array{product_id: int, unit_id: int, quantity: mixed, unit_cost: mixed}>}  $data
     */
    public function saveDraft(User $actor, array $data, ?Purchase $purchase = null): Purchase
    {
        return DB::transaction(function () use ($actor, $data, $purchase): Purchase {
            if ($purchase) {
                $purchase = $this->lockDraft($purchase);
                $purchase->items()->delete();
            } else {
                $day = now('Asia/Kuala_Lumpur')->format('Ymd');
                $purchase = Purchase::create([
                    'number' => sprintf('PO-%s-%04d', $day, $this->numbers->next('purchase', $day)),
                    'status' => PurchaseStatus::Draft,
                    'created_by' => $actor->id,
                ]);
            }

            $total = '0.00';

            foreach ($data['items'] as $index => $line) {
                $product = Product::findOrFail($line['product_id']);
                $factor = $this->factor($product, (int) $line['unit_id'], $index);
                $lineTotal = Decimal::multiply((string) $line['quantity'], (string) $line['unit_cost'], 2);
                $purchase->items()->create([...$line, 'factor' => $factor, 'line_total' => $lineTotal]);
                $total = bcadd($total, $lineTotal, 2);
            }

            $purchase->update(['supplier_id' => $data['supplier_id'] ?? null, 'total' => $total]);

            return $purchase;
        }, 3);
    }

    public function receive(User $actor, Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($actor, $purchase): Purchase {
            $purchase = $this->lockDraft($purchase);

            foreach ($purchase->items()->with('product')->orderBy('product_id')->orderBy('id')->get() as $item) {
                $this->inventory->move($actor, $item->product, Decimal::multiply($item->quantity, $item->factor, 3),
                    StockMovementType::PurchaseReceipt, ['purchase_item_id' => $item->id], $item->line_total);

                ProductPriceHistory::create([
                    'product_id' => $item->product_id,
                    'price_type' => PriceType::Purchase,
                    'unit_id' => $item->unit_id,
                    'price' => $item->unit_cost,
                    'purchase_item_id' => $item->id,
                    'changed_by' => $actor->id,
                    'effective_at' => now(),
                ]);
            }

            $purchase->update(['status' => PurchaseStatus::Received, 'received_at' => now(), 'received_by' => $actor->id]);
            $this->access->audit($actor, $purchase, 'purchase.received', new: ['number' => $purchase->number, 'total' => $purchase->total]);

            return $purchase;
        }, 3);
    }

    public function cancel(User $actor, Purchase $purchase): Purchase
    {
        return DB::transaction(function () use ($actor, $purchase): Purchase {
            $purchase = $this->lockDraft($purchase);
            $purchase->update(['status' => PurchaseStatus::Cancelled]);
            $this->access->audit($actor, $purchase, 'purchase.cancelled');

            return $purchase;
        });
    }

    private function lockDraft(Purchase $purchase): Purchase
    {
        $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);

        if ($purchase->status !== PurchaseStatus::Draft) {
            throw ValidationException::withMessages(['purchase' => 'Only a draft purchase can be changed.']);
        }

        return $purchase;
    }

    /**
     * How many base units one of the chosen unit holds.
     */
    private function factor(Product $product, int $unitId, int $index): string
    {
        if (! $product->track_stock) {
            throw ValidationException::withMessages(["items.{$index}.product_id" => "{$product->name} does not track stock."]);
        }

        if ($unitId === $product->base_unit_id) {
            return '1.000';
        }

        $pack = $product->units()->where('unit_id', $unitId)->first();

        if (! $pack) {
            throw ValidationException::withMessages(["items.{$index}.unit_id" => "That unit is not set up for {$product->name}."]);
        }

        return $pack->factor;
    }
}
