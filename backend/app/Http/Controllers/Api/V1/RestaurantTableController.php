<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\RestaurantTable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The restaurant floor: tables and the open order sitting at each.
 */
class RestaurantTableController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => RestaurantTable::with('openOrder:id,number,total,created_at,open_table_id')
            ->orderBy('label')
            ->get()
            ->map(fn (RestaurantTable $table) => [
                ...$table->only(['id', 'label', 'seats', 'is_active']),
                'open_order' => $table->openOrder?->only(['id', 'number', 'total', 'created_at']),
            ])]);
    }

    public function store(Request $request): JsonResponse
    {
        $table = RestaurantTable::create($this->validated($request));

        return response()->json(['data' => $table->only(['id', 'label', 'seats', 'is_active'])], 201);
    }

    public function update(Request $request, RestaurantTable $table): JsonResponse
    {
        $data = $this->validated($request, $table);

        if (($data['is_active'] ?? true) === false && $table->openOrder()->exists()) {
            throw ValidationException::withMessages(['is_active' => 'This table has an open order. Close it first.']);
        }

        $table->update($data);

        return response()->json(['data' => $table->only(['id', 'label', 'seats', 'is_active'])]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?RestaurantTable $table = null): array
    {
        return $request->validate([
            'label' => ['required', 'string', 'max:30', Rule::unique('restaurant_tables')->ignore($table)],
            'seats' => ['nullable', 'integer', 'min:1', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }
}
