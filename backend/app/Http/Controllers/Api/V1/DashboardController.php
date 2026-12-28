<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DebtStatus;
use App\Enums\OrderStatus;
use App\Enums\Permission;
use App\Enums\RoomStatus;
use App\Http\Controllers\Controller;
use App\Models\CreditApproval;
use App\Models\Debt;
use App\Models\InventoryBalance;
use App\Models\KtvRoom;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\RestaurantTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Permission-aware home screen numbers. Each figure is included only when the
 * caller may see it, so the endpoint itself just needs auth.
 */
class DashboardController extends Controller
{
    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = [];

        if ($user->can(Permission::OrdersView->value)) {
            $startOfDay = Carbon::today('Asia/Kuala_Lumpur')->utc();
            $done = Order::where('status', OrderStatus::Completed)->where('created_at', '>=', $startOfDay);

            $data['today'] = [
                'orders' => (clone $done)->count(),
                'net' => (clone $done)->sum('total'),
                'by_area' => (clone $done)->get()->groupBy(fn (Order $o) => $o->business_area->value)->map(fn ($g) => $g->sum('total')),
            ];
            $data['open_orders'] = Order::where('status', OrderStatus::Open)->count();
            $data['week'] = collect(range(6, 0))->map(function (int $ago) {
                $day = Carbon::today('Asia/Kuala_Lumpur')->subDays($ago);
                $net = Order::where('status', OrderStatus::Completed)
                    ->whereBetween('created_at', [$day->copy()->utc(), $day->copy()->addDay()->utc()])->sum('total');

                return ['date' => $day->toDateString(), 'label' => $day->format('D'), 'net' => $net];
            });

            $data['top_products'] = OrderItem::with('product:id,name')
                ->where('line_type', 'product')->whereNull('voided_at')
                ->whereIn('order_id', Order::where('status', OrderStatus::Completed)
                    ->where('created_at', '>=', Carbon::today('Asia/Kuala_Lumpur')->subDays(6)->utc())->select('id'))
                ->get()->groupBy('product_id')
                ->map(fn ($g) => ['product' => $g->first()->product?->name ?? '(removed)', 'qty' => $g->sum('quantity'), 'revenue' => $g->sum('line_total')])
                ->sortByDesc('revenue')->take(5)->values();
        }

        if ($user->can(Permission::CustomersApproveCredit->value)) {
            $data['pending_approvals'] = CreditApproval::where('status', 'pending')->count();
        }

        if ($user->can(Permission::CustomersView->value)) {
            $data['debt_outstanding'] = Debt::whereIn('status', [DebtStatus::Open, DebtStatus::Partial])->sum('outstanding_amount');
        }

        if ($user->can(Permission::InventoryView->value)) {
            $data['stock_value'] = InventoryBalance::sum('total_value');
            $data['low_stock'] = InventoryBalance::with('product:id,name')
                ->where('quantity', '>', 0)->where('quantity', '<', 10)->get()
                ->map(fn (InventoryBalance $b) => ['product' => $b->product?->name, 'quantity' => $b->quantity])
                ->sortBy('quantity')->take(5)->values();
        }

        if ($user->can(Permission::RestaurantView->value)) {
            $data['tables'] = ['occupied' => Order::whereNotNull('open_table_id')->count(), 'total' => RestaurantTable::where('is_active', true)->count()];
        }

        if ($user->can(Permission::KtvView->value)) {
            $data['rooms'] = ['occupied' => KtvRoom::where('status', RoomStatus::Occupied)->count(), 'total' => KtvRoom::count()];
        }

        return response()->json(['data' => $data]);
    }
}
