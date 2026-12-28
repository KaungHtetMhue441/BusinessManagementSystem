<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Http\Requests\CustomerRequest;
use App\Http\Requests\UpdateCreditLimitRequest;
use App\Http\Resources\CustomerResource;
use App\Models\Customer;
use App\Services\CustomerService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $customers) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();

        return CustomerResource::collection(Customer::query()
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'phone', 'code'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when($request->boolean('owing'), fn (Builder $query) => $query->where('debt_balance', '>', 0))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString())
            ->additional(['total_debt' => bcadd((string) Customer::sum('debt_balance'), '0', 2)]);
    }

    public function show(Customer $customer): CustomerResource
    {
        return new CustomerResource($customer);
    }

    public function store(CustomerRequest $request): CustomerResource
    {
        $data = $request->safe()->only(['name', 'phone', 'address', 'credit_limit']);

        abort_if(
            bccomp((string) ($data['credit_limit'] ?? '0'), '0', 2) > 0 && ! $request->user()->can(Permission::CustomersManageCreditLimit->value),
            403,
            'You are not allowed to set a credit limit.',
        );

        return new CustomerResource($this->customers->create($request->user(), $data));
    }

    public function update(CustomerRequest $request, Customer $customer): CustomerResource
    {
        return new CustomerResource($this->customers->update($request->user(), $customer, $request->safe()->only(['name', 'phone', 'address', 'status'])));
    }

    public function updateCreditLimit(UpdateCreditLimitRequest $request, Customer $customer): CustomerResource
    {
        return new CustomerResource($this->customers->update($request->user(), $customer, $request->validated(), 'customer.credit_limit_updated'));
    }
}
