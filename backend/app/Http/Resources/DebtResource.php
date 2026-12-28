<?php

namespace App\Http\Resources;

use App\Models\Debt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Debt
 */
class DebtResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'note' => $this->note,
            'original_amount' => $this->original_amount,
            'outstanding_amount' => $this->outstanding_amount,
            'status' => $this->status,
            'created_at' => $this->created_at,
        ];
    }
}
