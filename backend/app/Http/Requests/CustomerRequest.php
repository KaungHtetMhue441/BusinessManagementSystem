<?php

namespace App\Http\Requests;

use App\Enums\CustomerStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $customer = $this->route('customer');

        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 \-]{6,}$/', Rule::unique('customers')->ignore($customer)],
            'address' => ['nullable', 'string', 'max:255'],
            ...($customer
                ? ['status' => ['required', Rule::enum(CustomerStatus::class)]]
                : ['credit_limit' => ['sometimes', 'required', 'decimal:0,2', 'min:0', 'max:9999999999.99']]),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone.regex' => 'Enter a valid phone number.'];
    }
}
