<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class CustomerService
{
    public function __construct(private DocumentNumberService $numbers, private AccessGuard $access) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function create(User $actor, array $attributes): Customer
    {
        return DB::transaction(function () use ($actor, $attributes): Customer {
            $code = sprintf('C-%05d', $this->numbers->next('customer', 'all'));
            $customer = Customer::create([...$attributes, 'code' => $code]);
            $this->access->audit($actor, $customer, 'customer.created', new: $customer->only(['code', 'name', 'phone', 'credit_limit']));

            return $customer->refresh();
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function update(User $actor, Customer $customer, array $attributes, string $action = 'customer.updated'): Customer
    {
        return DB::transaction(function () use ($actor, $customer, $attributes, $action): Customer {
            $customer = Customer::lockForUpdate()->findOrFail($customer->id);
            $previous = $customer->only(array_keys($attributes));
            $customer->update($attributes);
            $this->access->audit($actor, $customer, $action, $previous, $customer->only(array_keys($attributes)));

            return $customer;
        });
    }
}
