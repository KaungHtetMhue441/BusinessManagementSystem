<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\PaymentPurpose;
use App\Http\Controllers\Controller;
use App\Http\Requests\OpeningBalanceRequest;
use App\Http\Requests\RepaymentRequest;
use App\Http\Resources\DebtResource;
use App\Http\Resources\DebtTransactionResource;
use App\Models\Customer;
use App\Models\Debt;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Services\DebtService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class DebtController extends Controller
{
    public function __construct(private DebtService $debts, private PaymentService $supplierPayments) {}

    public function paymentMethods(): JsonResponse
    {
        return response()->json(['data' => PaymentMethod::where('is_active', true)->orderBy('id')->get(['id', 'name'])]);
    }

    public function index(Customer $customer): AnonymousResourceCollection
    {
        return DebtResource::collection($customer->debts()->latest('id')->paginate(50));
    }

    public function transactions(Customer $customer): AnonymousResourceCollection
    {
        return DebtTransactionResource::collection($customer->debtTransactions()
            ->with(['user', 'payment.method', 'payment.reversal'])
            ->latest('id')
            ->paginate(25));
    }

    public function storeOpeningBalance(OpeningBalanceRequest $request, Customer $customer): DebtResource
    {
        return new DebtResource($this->debts->addOpeningBalance($request->user(), $customer, (string) $request->validated('amount'), $request->validated('note')));
    }

    public function cancelOpeningBalance(Request $request, Debt $debt): Response
    {
        $this->debts->cancelOpeningBalance($request->user(), $debt);

        return response()->noContent();
    }

    public function repay(RepaymentRequest $request, Customer $customer): JsonResponse
    {
        $data = $request->validated();
        $payment = $this->debts->repay($request->user(), $customer, [...$data, 'amount' => (string) $data['amount']]);

        return response()->json(['data' => $payment->only(['id', 'number', 'amount'])], 201);
    }

    public function reverse(Request $request, Payment $payment): JsonResponse
    {
        $reversal = $payment->purpose === PaymentPurpose::Purchase
            ? $this->supplierPayments->reverseSupplierPayment($request->user(), $payment)
            : $this->debts->reverse($request->user(), $payment);

        return response()->json(['data' => $reversal->only(['id', 'number', 'amount'])], 201);
    }
}
