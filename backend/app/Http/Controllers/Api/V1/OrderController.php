<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\BusinessArea;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompleteOrderRequest;
use App\Http\Requests\OrderRequest;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\CheckoutService;
use App\Services\OrderService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    private const RELATIONS = ['customer', 'items.unit', 'createdBy', 'payments.method', 'creditApprovals', 'ktvSession'];

    public function __construct(private OrderService $orders, private CheckoutService $checkout) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'order_type' => ['nullable', Rule::enum(OrderType::class)],
            'business_area' => ['nullable', Rule::enum(BusinessArea::class)],
            'today' => ['nullable', 'boolean'],
        ]);

        $today = ($filters['today'] ?? false) ? CarbonImmutable::now('Asia/Kuala_Lumpur')->startOfDay()->utc() : null;

        return OrderResource::collection(Order::with('customer')
            ->when($filters['status'] ?? null, fn (Builder $query, mixed $status) => $query->where('status', $status))
            ->when($filters['order_type'] ?? null, fn (Builder $query, mixed $type) => $query->where('order_type', $type))
            ->when($filters['business_area'] ?? null, fn (Builder $query, mixed $area) => $query->where('business_area', $area))
            ->when($today, fn (Builder $query, CarbonImmutable $start) => $query->where('created_at', '>=', $start)->where('created_at', '<', $start->addDay()))
            ->latest('id')
            ->paginate(25)
            ->withQueryString());
    }

    public function show(Order $order): OrderResource
    {
        return $this->resource($order);
    }

    public function store(OrderRequest $request): OrderResource
    {
        return $this->resource($this->orders->save($request->user(), $request->validated()));
    }

    public function update(OrderRequest $request, Order $order): OrderResource
    {
        return $this->resource($this->orders->save($request->user(), $request->validated(), $order));
    }

    public function cancel(Request $request, Order $order): OrderResource
    {
        return $this->resource($this->orders->cancel($request->user(), $order));
    }

    public function complete(CompleteOrderRequest $request, Order $order): OrderResource
    {
        return $this->resource($this->checkout->complete($request->user(), $order, $request->validated('payments'), (string) $request->validated('credit_amount')));
    }

    public function void(Request $request, Order $order): OrderResource
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->resource($this->checkout->void($request->user(), $order, $reason));
    }

    private function resource(Order $order): OrderResource
    {
        return new OrderResource($order->refresh()->load(self::RELATIONS));
    }
}
