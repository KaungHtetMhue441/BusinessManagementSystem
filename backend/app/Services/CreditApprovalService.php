<?php

namespace App\Services;

use App\Enums\CreditApprovalStatus;
use App\Models\CreditApproval;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Permission to sell on credit beyond a customer's limit, for one order and one amount.
 */
class CreditApprovalService
{
    public function __construct(private OrderService $orders, private AccessGuard $access) {}

    public function request(User $actor, Order $order, string $amount): CreditApproval
    {
        return DB::transaction(function () use ($actor, $order, $amount): CreditApproval {
            $order = $this->orders->lockOpen($order);
            $amount = bcadd($amount, '0', 2);

            if ($order->customer_id === null || bccomp($amount, $order->total, 2) > 0) {
                throw ValidationException::withMessages(['amount' => 'Choose a customer and an amount no more than the order total.']);
            }

            $customer = Customer::lockForUpdate()->findOrFail($order->customer_id);
            $order->creditApprovals()->whereIn('status', [CreditApprovalStatus::Pending, CreditApprovalStatus::Approved])
                ->update(['status' => CreditApprovalStatus::Expired]);

            return $order->creditApprovals()->create([
                'customer_id' => $customer->id,
                'amount' => $amount,
                'credit_limit_at_request' => $customer->credit_limit,
                'balance_at_request' => $customer->debt_balance,
                'status' => CreditApprovalStatus::Pending,
                'requested_by' => $actor->id,
            ]);
        });
    }

    public function decide(User $actor, CreditApproval $approval, bool $approve): CreditApproval
    {
        return DB::transaction(function () use ($actor, $approval, $approve): CreditApproval {
            $approval = CreditApproval::lockForUpdate()->findOrFail($approval->id);

            if ($approval->status !== CreditApprovalStatus::Pending) {
                throw ValidationException::withMessages(['approval' => 'This request has already been closed.']);
            }

            if ($approval->requested_by === $actor->id) {
                throw ValidationException::withMessages(['approval' => 'You cannot decide your own credit request.']);
            }

            $approval->update([
                'status' => $approve ? CreditApprovalStatus::Approved : CreditApprovalStatus::Rejected,
                'decided_by' => $actor->id,
                'decided_at' => now(),
            ]);
            $this->access->audit($actor, $approval, $approve ? 'credit.approved' : 'credit.rejected', new: ['amount' => $approval->amount]);

            return $approval;
        });
    }
}
