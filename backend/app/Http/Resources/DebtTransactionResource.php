<?php

namespace App\Http\Resources;

use App\Enums\PaymentPurpose;
use App\Models\DebtTransaction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin DebtTransaction
 */
class DebtTransactionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'amount' => $this->amount,
            'balance_after' => $this->balance_after,
            'created_at' => $this->created_at,
            'user' => $this->user->name,
            'payment' => $this->payment ? [
                'id' => $this->payment->id,
                'number' => $this->payment->number,
                'method' => $this->payment->method->name,
                'reference' => $this->payment->reference,
                'reversible' => $this->payment->purpose === PaymentPurpose::DebtRepayment && $this->payment->reversal === null,
            ] : null,
        ];
    }
}
