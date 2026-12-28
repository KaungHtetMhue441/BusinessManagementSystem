<?php

namespace App\Services;

use App\Enums\CreditApprovalStatus;
use App\Enums\KtvSessionStatus;
use App\Enums\LineType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Enums\ProductType;
use App\Models\Order;
use App\Models\Product;
use App\Models\RestaurantTable;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Open orders: create, change and cancel. Prices always come from the server.
 */
class OrderService
{
    public function __construct(private DocumentNumberService $numbers, private AccessGuard $access, private KtvService $ktv) {}

    /**
     * Creates an order, or replaces the lines of an open one.
     *
     * @param  array<string, mixed>  $data
     */
    public function save(User $actor, array $data, ?Order $order = null): Order
    {
        return DB::transaction(function () use ($actor, $data, $order): Order {
            if ($order) {
                $order = $this->lockOpen($order);
            } elseif ($existing = Order::where('idempotency_key', $data['idempotency_key'])->first()) {
                return $existing;
            }

            $lines = [];
            $subtotal = '0.00';

            foreach ($data['items'] as $index => $item) {
                $line = $this->line($item, $index);
                $subtotal = bcadd($subtotal, $line['line_total'], 2);
                $lines[] = $line;
            }

            if ($order) {
                // Charge lines (room time, companions) are kept and still count.
                $subtotal = bcadd($subtotal, (string) $order->items()
                    ->whereNull('voided_at')->where('line_type', '!=', LineType::Product)->sum('line_total'), 2);
            }

            $discount = bcadd((string) ($data['discount'] ?? '0'), '0', 2);

            if (bccomp($discount, $order->discount ?? '0', 2) !== 0) {
                $this->access->ensureHolds($actor, Permission::OrdersDiscount);
            }

            if (bccomp($discount, $subtotal, 2) > 0) {
                throw ValidationException::withMessages(['discount' => 'The discount is more than the subtotal.']);
            }

            $table = null;

            if ($tableId = ($data['restaurant_table_id'] ?? null)) {
                $table = RestaurantTable::lockForUpdate()->findOrFail($tableId);

                if (! $table->is_active) {
                    throw ValidationException::withMessages(['restaurant_table_id' => "Table {$table->label} is no longer in use."]);
                }

                if (Order::whereKeyNot($order?->id ?? 0)->where('open_table_id', $table->id)->exists()) {
                    throw ValidationException::withMessages(['restaurant_table_id' => "Table {$table->label} already has an open order."]);
                }
            }

            $attributes = [
                'business_area' => $data['business_area'],
                'order_type' => $data['order_type'],
                'customer_id' => $data['customer_id'] ?? null,
                'table_label' => $table?->label ?? ($data['table_label'] ?? null),
                'restaurant_table_id' => $table?->id,
                'subtotal' => $subtotal,
                'discount' => $discount,
                'tax' => '0.00',
                'total' => bcsub($subtotal, $discount, 2),
            ];

            if ($order) {
                // An approval was given for the old contents.
                $this->expireApprovals($order);
                $order->items()->where('line_type', LineType::Product)->delete();
                $order->update($attributes);
            } else {
                $day = now('Asia/Kuala_Lumpur')->format('Ymd');
                $order = Order::create([
                    ...$attributes,
                    'number' => sprintf('ORD-%s-%04d', $day, $this->numbers->next('order', $day)),
                    'status' => OrderStatus::Open,
                    'payment_status' => PaymentStatus::Unpaid,
                    'idempotency_key' => $data['idempotency_key'],
                    'created_by' => $actor->id,
                ]);
            }

            $order->items()->createMany($lines);

            return $order;
        }, 3);
    }

    public function cancel(User $actor, Order $order): Order
    {
        return DB::transaction(function () use ($actor, $order): Order {
            $order = $this->lockOpen($order);
            $this->expireApprovals($order);

            if ($session = $order->ktvSession()->where('status', KtvSessionStatus::Open)->first()) {
                $this->ktv->abandon($session);
            }

            $order->update(['status' => OrderStatus::Cancelled]);
            $this->access->audit($actor, $order, 'order.cancelled', new: ['number' => $order->number]);

            return $order;
        });
    }

    public function lockOpen(Order $order): Order
    {
        $order = Order::lockForUpdate()->findOrFail($order->id);

        if ($order->status !== OrderStatus::Open) {
            throw ValidationException::withMessages(['order' => 'This order is no longer open.']);
        }

        return $order;
    }

    private function expireApprovals(Order $order): void
    {
        $order->creditApprovals()
            ->whereIn('status', [CreditApprovalStatus::Pending, CreditApprovalStatus::Approved])
            ->update(['status' => CreditApprovalStatus::Expired]);
    }

    /**
     * @param  array{product_id: int, unit_id: int, quantity: mixed}  $item
     * @return array<string, mixed>
     */
    private function line(array $item, int $index): array
    {
        $product = Product::with('units')->findOrFail($item['product_id']);

        if (! $product->is_active || $product->type === ProductType::RawMaterial) {
            throw ValidationException::withMessages(["items.{$index}.product_id" => "{$product->name} is not for sale."]);
        }

        $unitId = (int) $item['unit_id'];
        $factor = '1.000';
        $price = $product->selling_price;

        if ($unitId !== $product->base_unit_id) {
            $pack = $product->units->firstWhere('unit_id', $unitId);

            if (! $pack) {
                throw ValidationException::withMessages(["items.{$index}.unit_id" => "That unit is not set up for {$product->name}."]);
            }

            $factor = $pack->factor;
            $price = $pack->selling_price ?? Decimal::multiply($price, $factor, 2);
        }

        return [
            'product_id' => $product->id,
            'line_type' => LineType::Product,
            'description' => $product->name,
            'unit_id' => $unitId,
            'factor' => $factor,
            'quantity' => (string) $item['quantity'],
            'unit_price' => $price,
            'line_total' => Decimal::multiply((string) $item['quantity'], $price, 2),
        ];
    }
}
