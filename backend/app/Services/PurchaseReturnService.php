<?php

namespace App\Services;

use App\Enums\PurchaseStatus;
use App\Enums\StockMovementType;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sends received goods back to the supplier: stock goes out and the amount owed goes down.
 */
class PurchaseReturnService
{
    public function __construct(private InventoryService $inventory, private DocumentNumberService $numbers, private AccessGuard $access) {}

    /**
     * @param  array{reason: string, idempotency_key: string, items: array<int, array{purchase_item_id: int, quantity: mixed}>}  $data
     */
    public function create(User $actor, Purchase $purchase, array $data): PurchaseReturn
    {
        return DB::transaction(function () use ($actor, $purchase, $data): PurchaseReturn {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);

            if ($existing = PurchaseReturn::where('idempotency_key', $data['idempotency_key'])->where('purchase_id', $purchase->id)->first()) {
                return $existing;
            }

            if ($purchase->status !== PurchaseStatus::Received) {
                throw ValidationException::withMessages(['purchase' => 'Only a received purchase can be returned.']);
            }

            $lines = $this->lines($purchase, $data['items']);
            $total = $lines->reduce(fn (string $sum, array $line): string => bcadd($sum, $line['line_total'], 2), '0.00');
            $owed = bcsub($purchase->netTotal(), $purchase->paid_amount, 2);

            if (bccomp($total, $owed, 2) > 0) {
                throw ValidationException::withMessages([
                    'items' => "The return is RM {$total} but only RM {$owed} is still owed. Reverse a supplier payment first.",
                ]);
            }

            $day = now('Asia/Kuala_Lumpur')->format('Ymd');
            $return = PurchaseReturn::create([
                'number' => sprintf('PR-%s-%04d', $day, $this->numbers->next('purchase_return', $day)),
                'purchase_id' => $purchase->id,
                'reason' => $data['reason'],
                'total' => $total,
                'idempotency_key' => $data['idempotency_key'],
                'user_id' => $actor->id,
            ]);

            foreach ($lines as $line) {
                $source = $line['item'];
                $item = $return->items()->create(['purchase_item_id' => $source->id, 'quantity' => $line['quantity'], 'line_total' => $line['line_total']]);
                $this->inventory->move($actor, $source->product, bcsub('0', Decimal::multiply($line['quantity'], $source->factor, 3), 3),
                    StockMovementType::PurchaseReturn, ['purchase_return_item_id' => $item->id]);
            }

            $purchase->settle($purchase->paid_amount, bcadd($purchase->returned_total, $total, 2));
            $this->access->audit($actor, $return, 'purchase.returned', new: ['number' => $return->number, 'total' => $total, 'reason' => $data['reason']]);

            return $return;
        }, 3);
    }

    /**
     * Prices each returned line and refuses more than what is left of it. Sorted by product for stock locking.
     *
     * @param  array<int, array{purchase_item_id: int, quantity: mixed}>  $requested
     */
    private function lines(Purchase $purchase, array $requested): Collection
    {
        $items = $purchase->items()->with('product')->get()->keyBy('id');

        return collect($requested)->map(function (array $line, int $index) use ($items): array {
            $item = $items->get($line['purchase_item_id'])
                ?? throw ValidationException::withMessages(["items.{$index}.purchase_item_id" => 'That line is not on this purchase.']);
            $returned = PurchaseReturnItem::where('purchase_item_id', $item->id)->get();
            $left = $returned->reduce(fn (string $rest, PurchaseReturnItem $done): string => bcsub($rest, $done->quantity, 3), $item->quantity);
            $valueLeft = $returned->reduce(fn (string $rest, PurchaseReturnItem $done): string => bcsub($rest, $done->line_total, 2), $item->line_total);
            $quantity = (string) $line['quantity'];

            if (bccomp($quantity, $left, 3) > 0) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "Only {$left} of {$item->product->name} can still be returned."]);
            }

            // The last part takes what is left, so rounding never returns more or less than was bought.
            $value = Decimal::multiply($quantity, $item->unit_cost, 2);
            $value = bccomp($quantity, $left, 3) === 0 || bccomp($value, $valueLeft, 2) > 0 ? $valueLeft : $value;

            return ['item' => $item, 'quantity' => $quantity, 'line_total' => $value];
        })->sortBy(fn (array $line): int => $line['item']->product_id)->values();
    }
}
