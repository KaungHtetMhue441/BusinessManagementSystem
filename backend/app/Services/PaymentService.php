<?php

namespace App\Services;

use App\Enums\PaymentDirection;
use App\Enums\PaymentPurpose;
use App\Enums\PurchasePaymentStatus;
use App\Enums\PurchaseStatus;
use App\Models\Payment;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates payment rows, and handles money paid to suppliers. Call record() and refund() inside a transaction.
 */
class PaymentService
{
    public function __construct(private DocumentNumberService $numbers, private AccessGuard $access) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function record(User $actor, array $attributes): Payment
    {
        $day = now('Asia/Kuala_Lumpur')->format('Ymd');

        return Payment::create([
            'idempotency_key' => (string) Str::uuid(),
            ...$attributes,
            'number' => sprintf('PAY-%s-%04d', $day, $this->numbers->next('payment', $day)),
            'user_id' => $actor->id,
            'paid_at' => now(),
        ]);
    }

    /**
     * Returns the money of an earlier payment with an opposite row.
     */
    public function refund(User $actor, Payment $payment): Payment
    {
        return $this->record($actor, [
            'direction' => $payment->direction === PaymentDirection::In ? PaymentDirection::Out : PaymentDirection::In,
            'purpose' => PaymentPurpose::Refund,
            'order_id' => $payment->order_id,
            'customer_id' => $payment->customer_id,
            'purchase_id' => $payment->purchase_id,
            'payment_method_id' => $payment->payment_method_id,
            'amount' => $payment->amount,
            'reversal_of_id' => $payment->id,
        ]);
    }

    /**
     * @param  array{amount: string, payment_method_id: int, reference?: string|null, idempotency_key: string}  $data
     */
    public function paySupplier(User $actor, Purchase $purchase, array $data): Payment
    {
        return DB::transaction(function () use ($actor, $purchase, $data): Payment {
            $purchase = Purchase::lockForUpdate()->findOrFail($purchase->id);

            if ($existing = Payment::where('idempotency_key', $data['idempotency_key'])->where('purchase_id', $purchase->id)->first()) {
                return $existing;
            }

            $paid = bcadd($purchase->paid_amount, $data['amount'], 2);

            if ($purchase->status !== PurchaseStatus::Received || bccomp($paid, $purchase->total, 2) > 0) {
                throw ValidationException::withMessages(['amount' => 'Only a received purchase can be paid, up to the amount still owed.']);
            }

            $payment = $this->record($actor, [...$data, 'direction' => PaymentDirection::Out, 'purpose' => PaymentPurpose::Purchase, 'purchase_id' => $purchase->id]);
            $this->setPaid($purchase, $paid);

            return $payment;
        }, 3);
    }

    public function reverseSupplierPayment(User $actor, Payment $payment): Payment
    {
        return DB::transaction(function () use ($actor, $payment): Payment {
            $purchase = Purchase::lockForUpdate()->findOrFail($payment->purchase_id);

            if ($payment->reversal()->exists()) {
                throw ValidationException::withMessages(['payment' => 'This payment has already been reversed.']);
            }

            $reversal = $this->refund($actor, $payment);
            $this->setPaid($purchase, bcsub($purchase->paid_amount, $payment->amount, 2));
            $this->access->audit($actor, $payment, 'payment.reversed', new: ['reversal' => $reversal->number]);

            return $reversal;
        }, 3);
    }

    private function setPaid(Purchase $purchase, string $paid): void
    {
        $purchase->update([
            'paid_amount' => $paid,
            'payment_status' => match (true) {
                bccomp($paid, '0', 2) === 0 => PurchasePaymentStatus::Unpaid,
                bccomp($paid, $purchase->total, 2) >= 0 => PurchasePaymentStatus::Paid,
                default => PurchasePaymentStatus::Partial,
            },
        ]);
    }
}
