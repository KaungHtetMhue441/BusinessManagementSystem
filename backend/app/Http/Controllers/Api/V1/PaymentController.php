<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Purchase;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    /**
     * One business day in Kuala Lumpur, with net totals per method.
     */
    public function index(Request $request): JsonResponse
    {
        $date = $request->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? now('Asia/Kuala_Lumpur')->toDateString();
        $start = Carbon::parse($date, 'Asia/Kuala_Lumpur')->utc();

        $payments = Payment::with(['method', 'order', 'customer', 'purchase', 'user'])
            ->where('paid_at', '>=', $start)->where('paid_at', '<', $start->copy()->addDay())
            ->latest('id')->get();
        $totals = [];

        foreach ($payments as $payment) {
            $signed = $payment->direction->value === 'in' ? $payment->amount : bcsub('0', $payment->amount, 2);
            $totals[$payment->method->name] = bcadd($totals[$payment->method->name] ?? '0', $signed, 2);
        }

        return response()->json([
            'date' => $date,
            'totals' => (object) $totals,
            'data' => $payments->map(fn (Payment $payment) => [
                'id' => $payment->id,
                'number' => $payment->number,
                'direction' => $payment->direction,
                'purpose' => $payment->purpose,
                'for' => $payment->order?->number ?? $payment->purchase?->number ?? $payment->customer?->name,
                'method' => $payment->method->name,
                'amount' => $payment->amount,
                'by' => $payment->user->name,
                'at' => $payment->paid_at,
            ]),
        ]);
    }

    public function paySupplier(Request $request, Purchase $purchase): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'decimal:0,2', 'min:0.01', 'max:9999999999.99'],
            'payment_method_id' => ['required', 'integer', Rule::exists('payment_methods', 'id')->where('is_active', true)],
            'reference' => ['nullable', 'string', 'max:100'],
            'idempotency_key' => ['required', 'uuid'],
        ]);
        $payment = $this->payments->paySupplier($request->user(), $purchase, [...$data, 'amount' => (string) $data['amount']]);

        return response()->json(['data' => $payment->only(['id', 'number', 'amount'])], 201);
    }
}
