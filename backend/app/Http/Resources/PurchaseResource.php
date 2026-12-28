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
