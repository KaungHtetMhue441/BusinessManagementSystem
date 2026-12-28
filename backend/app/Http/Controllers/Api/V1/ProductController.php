<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class ProductController extends Controller
{
    private const RELATIONS = ['category', 'baseUnit', 'units.unit', 'inventoryBalance'];

    public function __construct(private ProductService $products) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $search = $request->string('search')->trim()->limit(100, '')->toString();
        $barcode = $request->string('barcode')->trim()->limit(50, '')->toString();

        return ProductResource::collection(Product::with(self::RELATIONS)
            ->when($search !== '', fn (Builder $query) => $query->whereAny(['name', 'sku', 'barcode'], 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->when($barcode !== '', fn (Builder $query) => $query->where('barcode', $barcode))
            ->when($request->boolean('sellable'), fn (Builder $query) => $query->where('is_active', true)->where('type', '!=', 'raw_material'))
            ->when($request->boolean('tracked'), fn (Builder $query) => $query->where('track_stock', true))
            ->orderBy('name')
            ->paginate(25)
            ->withQueryString());
    }

    /**
     * Every stock-tracked product, for dropdowns.
     */
    public function options(): JsonResponse
    {
        return response()->json(['data' => Product::with(['baseUnit', 'units.unit'])->where('track_stock', true)->orderBy('name')->get()->map(fn (Product $product) => [
            'id' => $product->id,
            'name' => $product->name,
            'units' => collect([['unit_id' => $product->base_unit_id, 'symbol' => $product->baseUnit->symbol]])
                ->concat($product->units->map(fn ($pack) => ['unit_id' => $pack->unit_id, 'symbol' => $pack->unit->symbol])),
        ])]);
    }

    public function store(ProductRequest $request): ProductResource
    {
        return new ProductResource($this->products->save($request->user(), $request->validated())->load(self::RELATIONS));
    }

    public function update(ProductRequest $request, Product $product): ProductResource
    {
        return new ProductResource($this->products->save($request->user(), $request->validated(), $product)->load(self::RELATIONS));
    }

    public function destroy(Request $request, Product $product): Response
    {
        $this->products->archive($request->user(), $product);

        return response()->noContent();
    }

    public function prices(Product $product): JsonResponse
    {
        return response()->json(['data' => $product->priceHistories()->with(['unit', 'changedBy'])->latest('id')->limit(50)->get()->map(fn ($entry) => [
            'id' => $entry->id,
            'type' => $entry->price_type,
            'price' => $entry->price,
            'unit' => $entry->unit->symbol,
            'by' => $entry->changedBy->name,
            'at' => $entry->effective_at,
        ])]);
    }
}
