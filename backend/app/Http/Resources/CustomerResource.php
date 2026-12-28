<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Customer
 */
class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $available = bcsub($this->credit_limit, $this->debt_balance, 2);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'phone' => $this->phone,
            'address' => $this->address,
            'status' => $this->status,
            'credit_limit' => $this->credit_limit,
            'debt_balance' => $this->debt_balance,
            'available_credit' => bccomp($available, '0', 2) > 0 ? $available : '0.00',
        ];
    }
}
