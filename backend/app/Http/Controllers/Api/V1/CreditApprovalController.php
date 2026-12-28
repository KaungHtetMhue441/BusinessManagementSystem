<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CreditApprovalStatus;
use App\Http\Controllers\Controller;
use App\Models\CreditApproval;
use App\Models\Order;
use App\Services\CreditApprovalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CreditApprovalController extends Controller
{
    public function __construct(private CreditApprovalService $approvals) {}

    public function index(): JsonResponse
    {
        $pending = CreditApproval::with(['order', 'customer', 'requestedBy'])
            ->where('status', CreditApprovalStatus::Pending)->oldest('id')->limit(100)->get();

        return response()->json(['data' => $pending->map(fn (CreditApproval $approval) => [
            'id' => $approval->id,
            'order_id' => $approval->order_id,
            'order_number' => $approval->order->number,
            'customer' => $approval->customer->name,
            'amount' => $approval->amount,
            'credit_limit' => $approval->customer->credit_limit,
            'debt_balance' => $approval->customer->debt_balance,
            'requested_by' => $approval->requestedBy->name,
        ])]);
    }

    public function store(Request $request, Order $order): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'decimal:0,2', 'gt:0']]);
        $approval = $this->approvals->request($request->user(), $order, (string) $data['amount']);

        return response()->json(['data' => $approval->only(['id', 'amount', 'status'])], 201);
    }

    public function decide(Request $request, CreditApproval $approval): JsonResponse
    {
        $data = $request->validate(['approve' => ['required', 'boolean']]);
        $approval = $this->approvals->decide($request->user(), $approval, (bool) $data['approve']);

        return response()->json(['data' => $approval->only(['id', 'amount', 'status'])]);
    }
}
