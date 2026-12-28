<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompleteOrderRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'credit_amount' => ['required', 'decimal:0,2', 'min:0'],
            'payments' => ['present', 'array', 'max:5'],
            'payments.*.payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'payments.*.amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'payments.*.reference' => ['nullable', 'string', 'max:100'],
        ];
    }
}
