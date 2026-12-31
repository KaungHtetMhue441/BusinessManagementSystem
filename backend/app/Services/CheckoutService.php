<?php

namespace App\Services;

use App\Enums\CreditApprovalStatus;
use App\Enums\CustomerStatus;
use App\Enums\DebtStatus;
use App\Enums\DebtTransactionType;
use App\Enums\KtvSessionStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentDirection;
use App\Enums\PaymentPurpose;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completing and voiding orders: the only places where a sale moves money, stock and debt.
 * Locks are always taken in the order: order, customer, stock.
 */
class CheckoutService
{
    public function __construct(
        private OrderService $orders,
        private InventoryService $inventory,
        private DebtService $debts,
        private PaymentService $payments,
        private AccessGuard $access,
    ) {}

    /**
     * Whatever the payments do not cover becomes credit for the order's customer.
     *
     * @param  array<int, array{payment_method_id: int, amount: mixed, reference?: string|null}>  $payments
     * @param  string  $credit  The credit amount the cashier saw, so a changed total cannot create debt unnoticed.
     */
    public function complete(User $actor, Order $order, array $payments, string $credit): Order
    {
        return DB::transaction(function () use ($actor, $order, $payments, $credit): Order {
            $order = $this->orders->lockOpen($order);

            if ($order->ktvSession()->where('status', KtvSessionStatus::Open)->exists()) {
                throw ValidationException::withMessages(['order' => 'Close the KTV session before taking payment.']);
            }

            $items = $order->items()->with('product')->whereNull('voided_at')->get();

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['order' => 'Add at least one item.']);
            }

            $paid = array_reduce($payments, fn (string $sum, array $payment): string => bcadd($sum, (string) $payment['amount'], 2), '0.00');
            $due = bcsub($order->total, $paid, 2);

            if (bccomp($due, '0', 2) < 0) {
                throw ValidationException::withMessages(['payments' => 'The payments are more than the total.']);
            }

            if (bccomp($due, $credit, 2) !== 0) {
                throw ValidationException::withMessages(['credit_amount' => "The unpaid amount is RM {$due}. Check the payments and try again."]);
            }

            $customer = bccomp($due, '0', 2) > 0 ? $this->creditCustomer($order, $due) : null;

            foreach ($items->sortBy('product_id') as $item) {
                if ($item->product && ! $item->product->is_active) {
                    throw ValidationException::withMessages(['items' => "{$item->product->name} is no longer for sale."]);
                }

                if (! $item->product?->track_stock) {
                    continue;
                }

                $movement = $this->inventory->move($actor, $item->product, bcsub('0', Decimal::multiply($item->quantity, $item->factor, 3), 3),
                    StockMovementType::Sale, ['order_item_id' => $item->id]);
                $item->update(['unit_cost' => Decimal::divide(bcsub('0', $movement->total_cost, 2), $item->quantity, 4)]);
            }

            foreach ($payments as $payment) {
                $this->payments->record($actor, [
                    ...$payment,
                    'direction' => PaymentDirection::In,
                    'purpose' => PaymentPurpose::Order,
                    'order_id' => $order->id,
                    'customer_id' => $order->customer_id,
                ]);
            }

            if ($customer) {
                $this->debts->chargeOrder($actor, $customer, $order, $due);
            }

            $order->update([
                'status' => OrderStatus::Completed,
                'paid_amount' => $paid,
                'credit_amount' => $due,
                'completed_at' => now(),
                'payment_status' => match (true) {
                    bccomp($due, '0', 2) === 0 => PaymentStatus::Paid,
                    bccomp($paid, '0', 2) === 0 => PaymentStatus::Credit,
                    default => PaymentStatus::Partial,
                },
            ]);

            return $order;
        }, 3);
    }

    /**
     * Undoes a completed order with new rows: refunds, returned stock and a cancelled debt.
     */
    public function void(User $actor, Order $order, string $reason): Order
    {
        return DB::transaction(function () use ($actor, $order, $reason): Order {
            $order = Order::lockForUpdate()->findOrFail($order->id);

            if ($order->status !== OrderStatus::Completed) {
                throw ValidationException::withMessages(['order' => 'Only a completed order can be voided.']);
            }

            $customer = $order->customer_id ? Customer::lockForUpdate()->findOrFail($order->customer_id) : null;

            if ($debt = $order->debt()->lockForUpdate()->first()) {
                if ($debt->status !== DebtStatus::Open) {
                    throw ValidationException::withMessages(['order' => 'The customer has already repaid part of this debt. Reverse that repayment first.']);
                }

                $amount = $debt->outstanding_amount;
                $debt->update(['outstanding_amount' => '0.00', 'status' => DebtStatus::WrittenOff]);
                $this->debts->record($actor, $customer, $debt, DebtTransactionType::Adjustment, bcsub('0', $amount, 2));
            }

            foreach ($order->items()->with('product')->get()->sortBy('product_id') as $item) {
                $sale = $item->stockMovements()->where('type', StockMovementType::Sale)->first();

                if ($sale) {
                    $this->inventory->move($actor, $item->product, bcsub('0', $sale->quantity, 3), StockMovementType::SaleReturn,
                        ['order_item_id' => $item->id], bcsub('0', $sale->total_cost, 2));
                }
            }

            foreach (Payment::where('order_id', $order->id)->where('purpose', PaymentPurpose::Order)->get() as $payment) {
                $this->payments->refund($actor, $payment);
            }

            $order->update(['status' => OrderStatus::Voided, 'voided_at' => now()]);
            $this->access->audit($actor, $order, 'order.voided', new: ['number' => $order->number, 'reason' => $reason]);

            return $order;
        }, 3);
    }

    private function creditCustomer(Order $order, string $amount): Customer
    {
        if ($order->customer_id === null) {
            throw ValidationException::withMessages(['customer_id' => 'Only registered customers can buy on credit.']);
        }

        $customer = Customer::lockForUpdate()->findOrFail($order->customer_id);

        if ($customer->status !== CustomerStatus::Active) {
            throw ValidationException::withMessages(['customer_id' => 'This customer is blocked from credit.']);
        }

        if (bccomp(bcadd($customer->debt_balance, $amount, 2), $customer->credit_limit, 2) <= 0) {
            return $customer;
        }

        $approval = $order->creditApprovals()->where('status', CreditApprovalStatus::Approved)->lockForUpdate()->first();

        // The approver saw a balance and limit; a worse situation needs a new decision.
        if (! $approval || bccomp($approval->amount, $amount, 2) !== 0
            || bccomp($customer->debt_balance, $approval->balance_at_request, 2) > 0
            || bccomp($customer->credit_limit, $approval->credit_limit_at_request, 2) < 0) {
            throw ValidationException::withMessages(['approval' => 'This is over the credit limit and needs approval for this amount.']);
        }

        $approval->update(['status' => CreditApprovalStatus::Used]);

        return $customer;
    }
}
