<?php

namespace App\Http\Requests;

use App\Enums\ProductType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $product = $this->route('product');

        return [
            'name' => ['required', 'string', 'max:255'],
            'sku' => ['required', 'string', 'max:50', Rule::unique('products')->ignore($product)],
            'barcode' => ['nullable', 'string', 'max:50', Rule::unique('products')->ignore($product)],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'base_unit_id' => ['required', 'integer', 'exists:units,id'],
            'type' => ['required', Rule::enum(ProductType::class)],
            'selling_price' => ['required', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
            'is_active' => ['required', 'boolean'],
            'units' => ['present', 'array', 'max:10'],
            'units.*.unit_id' => ['required', 'integer', 'distinct', 'exists:units,id'],
            'units.*.factor' => ['required', 'decimal:0,3', 'gt:0', 'max:999999'],
            'units.*.selling_price' => ['nullable', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];
    }
}
