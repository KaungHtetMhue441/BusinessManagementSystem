<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PurchaseRequest;
use App\Http\Requests\PurchaseReturnRequest;
use App\Http\Resources\PurchaseResource;
use App\Models\Purchase;
use App\Services\PurchaseReturnService;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PurchaseController extends Controller
{
    private const RELATIONS = ['supplier', 'items.product', 'items.unit', 'items.returnItems', 'payments.method', 'payments.reversal', 'returns.user'];

    public function __construct(private PurchaseService $purchases) {}

    public function index(): AnonymousResourceCollection
    {
        return PurchaseResource::collection(Purchase::with('supplier')->latest('id')->paginate(25));
    }

    public function show(Purchase $purchase): PurchaseResource
    {
        return new PurchaseResource($purchase->load(self::RELATIONS));
    }

    public function store(PurchaseRequest $request): PurchaseResource
    {
        return new PurchaseResource($this->purchases->saveDraft($request->user(), $request->validated())->load(self::RELATIONS));
    }

    public function update(PurchaseRequest $request, Purchase $purchase): PurchaseResource
    {
        return new PurchaseResource($this->purchases->saveDraft($request->user(), $request->validated(), $purchase)->load(self::RELATIONS));
    }

    public function receive(Request $request, Purchase $purchase): PurchaseResource
    {
        return new PurchaseResource($this->purchases->receive($request->user(), $purchase)->load(self::RELATIONS));
    }

    public function storeReturn(PurchaseReturnRequest $request, Purchase $purchase, PurchaseReturnService $returns): PurchaseResource
    {
        $returns->create($request->user(), $purchase, $request->validated());

        return new PurchaseResource($purchase->refresh()->load(self::RELATIONS));
    }

    public function cancel(Request $request, Purchase $purchase): PurchaseResource
    {
        return new PurchaseResource($this->purchases->cancel($request->user(), $purchase)->load(self::RELATIONS));
    }
}
