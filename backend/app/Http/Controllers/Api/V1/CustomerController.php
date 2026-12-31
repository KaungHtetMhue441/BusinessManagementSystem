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
        $status = $request->string('status')->toString();
        $debt = $request->string('debt')->toString();
        $sort = $request->string('sort')->toString();
        $customers = Customer::query()
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'phone', 'code'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when(in_array($status, ['active', 'blocked'], true), fn (Builder $query) => $query->where('status', $status))
            ->when($debt === 'owing' || $request->boolean('owing'), fn (Builder $query) => $query->where('debt_balance', '>', 0))
            ->when($debt === 'clear', fn (Builder $query) => $query->where('debt_balance', '<=', 0));

        if ($sort === 'debt_desc') {
            $customers->orderByDesc('debt_balance')->orderBy('name');
        } elseif ($sort === 'debt_asc') {
            $customers->orderBy('debt_balance')->orderBy('name');
        } else {
            $customers->orderBy('name');
        }

        return CustomerResource::collection($customers
            ->paginate(25)
            ->withQueryString())
            ->additional([
                'total_customers' => Customer::count(),
                'owing_customers' => Customer::where('debt_balance', '>', 0)->count(),
                'total_debt' => bcadd((string) Customer::sum('debt_balance'), '0', 2),
            ]);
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
