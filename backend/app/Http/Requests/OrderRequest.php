<?php

namespace App\Http\Requests;

use App\Enums\BusinessArea;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrderRequest extends FormRequest
{
    /**
     * KTV orders are created by KTV sessions, not here.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'business_area' => ['required', Rule::in($this->route('order')?->business_area === BusinessArea::Ktv ? ['ktv'] : ['restaurant', 'grocery'])],
            'order_type' => ['required', Rule::in(match (true) {
                $this->route('order')?->business_area === BusinessArea::Ktv => ['ktv_session'],
                $this->input('business_area') === 'grocery' => ['retail'],
                default => ['dine_in', 'takeaway'],
            })],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
            'table_label' => ['nullable', 'string', 'max:30'],
            'restaurant_table_id' => [$this->input('order_type') === 'dine_in' ? 'required' : 'nullable', 'integer', 'exists:restaurant_tables,id'],
            'discount' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'idempotency_key' => [$this->route('order') ? 'exclude' : 'required', 'uuid'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.unit_id' => ['required', 'integer', 'exists:units,id'],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
        ];
    }
}
