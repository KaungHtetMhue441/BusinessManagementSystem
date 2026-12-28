<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StockAdjustmentRequest;
use App\Http\Requests\StockUsageRequest;
use App\Models\InventoryBalance;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockDocumentService;
use Illuminate\Http\JsonResponse;

class InventoryController extends Controller
{
    public function __construct(private StockDocumentService $documents) {}

    public function summary(): JsonResponse
    {
        return response()->json(['data' => ['total_value' => bcadd((string) InventoryBalance::sum('total_value'), '0', 2)]]);
    }

    public function movements(Product $product): JsonResponse
    {
        $movements = StockMovement::with('user')->where('product_id', $product->id)->latest('id')->limit(50)->get();

        return response()->json(['data' => $movements->map(fn (StockMovement $movement) => [
            'id' => $movement->id,
            'type' => $movement->type,
            'quantity' => $movement->quantity,
            'unit_cost' => $movement->unit_cost,
            'quantity_after' => $movement->quantity_after,
            'by' => $movement->user->name,
            'at' => $movement->created_at,
        ])]);
    }

    public function usage(StockUsageRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->documents->recordUsage($request->user(), $request->validated())->only(['id', 'number'])], 201);
    }

    public function adjustment(StockAdjustmentRequest $request): JsonResponse
    {
        return response()->json(['data' => $this->documents->adjust($request->user(), $request->validated())->only(['id', 'number'])], 201);
    }
}
