<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\BusinessArea;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Small lookup lists: categories, units and suppliers.
 */
class CatalogController extends Controller
{
    public function categories(): JsonResponse
    {
        return response()->json(['data' => Category::orderBy('name')->get(['id', 'name', 'business_area'])]);
    }

    public function saveCategory(Request $request, ?Category $category = null): JsonResponse
    {
        $data = $request->validate([
            'business_area' => ['required', Rule::enum(BusinessArea::class)],
            'name' => ['required', 'string', 'max:100', Rule::unique('categories')->ignore($category)->where('business_area', $request->input('business_area'))],
        ]);

        return $this->save($category ?? new Category, $data);
    }

    public function units(): JsonResponse
    {
        return response()->json(['data' => Unit::orderBy('id')->get(['id', 'name', 'symbol'])]);
    }

    public function saveUnit(Request $request): JsonResponse
    {
        return $this->save(new Unit, $request->validate([
            'name' => ['required', 'string', 'max:50', 'unique:units'],
            'symbol' => ['required', 'string', 'max:10'],
        ]));
    }

    public function suppliers(): JsonResponse
    {
        return response()->json(['data' => Supplier::orderBy('name')->get(['id', 'name', 'phone', 'address', 'is_active'])]);
    }

    public function saveSupplier(Request $request, ?Supplier $supplier = null): JsonResponse
    {
        return $this->save($supplier ?? new Supplier, $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
        ]));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function save(Category|Unit|Supplier $model, array $data): JsonResponse
    {
        $model->fill($data)->save();

        return response()->json(['data' => $model], $model->wasRecentlyCreated ? 201 : 200);
    }
}
