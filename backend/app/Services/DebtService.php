<?php

namespace App\Services;

use App\Enums\DebtStatus;
use App\Enums\DebtTransactionType;
use App\Enums\PaymentDirection;
use App\Enums\PaymentPurpose;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * All changes to what customers owe. Every method locks the customer first, so changes
 * for one customer happen one at a time. Amounts are decimal strings, never floats.
 */
class DebtService
{
    public function __construct(private PaymentService $payments, private AccessGuard $access) {}

    /**
     * Call inside a transaction that already locked the customer.
     */
    public function chargeOrder(User $actor, Customer $customer, Order $order, string $amount): void
    {
        $debt = $customer->debts()->create([
            'order_id' => $order->id,
            'original_amount' => $amount,
            'outstanding_amount' => $amount,
            'status' => DebtStatus::Open,
        ]);
        $this->record($actor, $customer, $debt, DebtTransactionType::Charge, $amount);
    }

    public function addOpeningBalance(User $actor, Customer $customer, string $amount, string $note): Debt
    {
        return DB::transaction(function () use ($actor, $customer, $amount, $note): Debt {
            $customer = $this->lock($customer->id);
            $debt = $customer->debts()->create([
                'original_amount' => $amount,
                'outstanding_amount' => $amount,
                'status' => DebtStatus::Open,
                'note' => $note,
            ]);
            $this->record($actor, $customer, $debt, DebtTransactionType::Charge, $amount);
            $this->access->audit($actor, $debt, 'debt.opening_added', new: ['amount' => $amount, 'note' => $note]);

            return $debt;
        }, 3);
    }

    public function cancelOpeningBalance(User $actor, Debt $debt): void
    {
        DB::transaction(function () use ($actor, $debt): void {
            $customer = $this->lock($debt->customer_id);
            $debt = Debt::lockForUpdate()->findOrFail($debt->id);

            if ($debt->order_id !== null || $debt->status !== DebtStatus::Open) {
                throw ValidationException::withMessages(['debt' => 'Only an opening balance with no repayments can be cancelled.']);
            }

            $amount = $debt->outstanding_amount;
            $debt->update(['outstanding_amount' => '0.00', 'status' => DebtStatus::WrittenOff]);
            $this->record($actor, $customer, $debt, DebtTransactionType::Adjustment, bcsub('0', $amount, 2));
            $this->access->audit($actor, $debt, 'debt.opening_cancelled', ['amount' => $amount]);
        }, 3);
    }

    /**
     * Pays the oldest debts first. Sending the same idempotency key again returns the first payment.
     *
     * @param  array{amount: string, payment_method_id: int, reference?: string|null, idempotency_key: string}  $data
     */
    public function repay(User $actor, Customer $customer, array $data): Payment
    {
        return DB::transaction(function () use ($actor, $customer, $data): Payment {
            $customer = $this->lock($customer->id);
            $amount = bcadd($data['amount'], '0', 2);

            if ($existing = Payment::where('idempotency_key', $data['idempotency_key'])->first()) {
                if ($existing->customer_id !== $customer->id || $existing->amount !== $amount) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request was already used for another payment.']);
                }

                return $existing;
            }

            if (bccomp($amount, $customer->debt_balance, 2) > 0) {
                throw ValidationException::withMessages(['amount' => "The payment is more than the outstanding debt of RM {$customer->debt_balance}."]);
            }

            $payment = $this->payments->record($actor, [
                ...$data,
                'direction' => PaymentDirection::In,
                'purpose' => PaymentPurpose::DebtRepayment,
                'customer_id' => $customer->id,
                'amount' => $amount,
            ]);

            $remaining = $amount;
            $debts = $customer->debts()->whereIn('status', [DebtStatus::Open, DebtStatus::Partial])
                ->orderBy('created_at')->orderBy('id')->lockForUpdate()->get();

            foreach ($debts as $debt) {
                if (bccomp($remaining, '0', 2) <= 0) {
                    break;
                }

                $applied = bccomp($remaining, $debt->outstanding_amount, 2) < 0 ? $remaining : $debt->outstanding_amount;
                $this->setOutstanding($debt, bcsub($debt->outstanding_amount, $applied, 2));
                $this->record($actor, $customer, $debt, DebtTransactionType::Repayment, bcsub('0', $applied, 2), $payment);
                $remaining = bcsub($remaining, $applied, 2);
            }

            return $payment;
        }, 3);
    }

    /**
     * Undoes a repayment with new rows. The original payment is kept.
     */
    public function reverse(User $actor, Payment $payment): Payment
    {
        return DB::transaction(function () use ($actor, $payment): Payment {
            if ($payment->purpose !== PaymentPurpose::DebtRepayment) {
                throw ValidationException::withMessages(['payment' => 'Only debt repayments can be reversed here.']);
            }

            $customer = $this->lock($payment->customer_id);
            $payment = Payment::lockForUpdate()->findOrFail($payment->id);

            if ($payment->reversal()->exists()) {
                throw ValidationException::withMessages(['payment' => 'This payment has already been reversed.']);
            }

            $reversal = $this->payments->refund($actor, $payment);

            foreach ($payment->debtTransactions()->orderBy('id')->get() as $entry) {
                $debt = Debt::lockForUpdate()->findOrFail($entry->debt_id);
                $restored = bcsub('0', $entry->amount, 2);
                $this->setOutstanding($debt, bcadd($debt->outstanding_amount, $restored, 2));
                $this->record($actor, $customer, $debt, DebtTransactionType::Reversal, $restored, $reversal);
            }

            $this->access->audit($actor, $payment, 'payment.reversed', new: ['reversal' => $reversal->number]);

            return $reversal;
        }, 3);
    }

    private function lock(int $customerId): Customer
    {
        return Customer::lockForUpdate()->findOrFail($customerId);
    }

    private function setOutstanding(Debt $debt, string $outstanding): void
    {
        $status = match (true) {
            bccomp($outstanding, '0', 2) === 0 => DebtStatus::Paid,
            bccomp($outstanding, $debt->original_amount, 2) === 0 => DebtStatus::Open,
            default => DebtStatus::Partial,
        };

        $debt->update(['outstanding_amount' => $outstanding, 'status' => $status]);
    }

    /**
     * Updates the customer's balance and writes the matching ledger row. The customer must be locked.
     */
    public function record(User $actor, Customer $customer, Debt $debt, DebtTransactionType $type, string $amount, ?Payment $payment = null): void
    {
        $customer->forceFill(['debt_balance' => bcadd($customer->debt_balance, $amount, 2)])->save();

        $debt->transactions()->create([
            'customer_id' => $customer->id,
            'payment_id' => $payment?->id,
            'type' => $type,
            'amount' => $amount,
            'balance_after' => $customer->debt_balance,
            'user_id' => $actor->id,
        ]);
    }
}
