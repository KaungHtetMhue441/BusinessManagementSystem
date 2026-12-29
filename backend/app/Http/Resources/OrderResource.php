<?php

namespace App\Http\Resources;

use App\Enums\KtvSessionStatus;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * Item costs are never included: cashiers see orders.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'number', 'business_area', 'order_type', 'table_label', 'restaurant_table_id', 'status', 'payment_status', 'customer_id',
                'subtotal', 'discount', 'tax', 'total', 'paid_amount', 'credit_amount', 'created_at']),
            'customer' => $this->customer?->name,
            'ktv_session_id' => $this->whenLoaded('ktvSession', fn () => $this->ktvSession?->id),
            'ktv_session_open' => $this->whenLoaded('ktvSession', fn () => $this->ktvSession?->status === KtvSessionStatus::Open),
            'created_by' => $this->whenLoaded('createdBy', fn () => $this->createdBy->name),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'product_id' => $item->product_id,
                'line_type' => $item->line_type,
                'description' => $item->description,
                'unit_id' => $item->unit_id,
                'unit' => $item->unit?->symbol,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'voided' => $item->voided_at !== null,
            ])),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'number' => $payment->number,
                'direction' => $payment->direction,
                'method' => $payment->method->name,
                'amount' => $payment->amount,
            ])),
            'approval' => $this->whenLoaded('creditApprovals', fn () => $this->creditApprovals->sortByDesc('id')->first()?->only(['status', 'amount'])),
        ];
    }
}
