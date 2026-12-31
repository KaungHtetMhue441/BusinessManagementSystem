<?php

namespace App\Http\Resources;

use App\Models\Purchase;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Purchase
 */
class PurchaseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'total' => $this->total,
            'paid_amount' => $this->paid_amount,
            'returned_total' => $this->returned_total ?? '0.00',
            'returns' => $this->whenLoaded('returns', fn () => $this->returns->map(fn ($return) => [
                'id' => $return->id,
                'number' => $return->number,
                'reason' => $return->reason,
                'total' => $return->total,
                'by' => $return->user->name,
                'at' => $return->created_at,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'number' => $payment->number,
                'method' => $payment->method->name,
                'amount' => $payment->amount,
                'direction' => $payment->direction,
                'reversible' => $payment->reversal_of_id === null && $payment->reversal === null,
            ])),
            'supplier_id' => $this->supplier_id,
            'supplier' => $this->supplier?->name,
            'created_at' => $this->created_at,
            'received_at' => $this->received_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'id' => $item->id,
                'returned_quantity' => $item->returnItems->reduce(fn (string $sum, $done): string => bcadd($sum, $done->quantity, 3), '0.000'),
                'product_id' => $item->product_id,
                'product' => $item->product->name,
                'unit_id' => $item->unit_id,
                'unit' => $item->unit->symbol,
                'quantity' => $item->quantity,
                'unit_cost' => $item->unit_cost,
                'line_total' => $item->line_total,
            ])),
        ];
    }
}
