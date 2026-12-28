<?php

namespace App\Http\Resources;

use App\Enums\Permission;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * Stock and cost are only for people who may view inventory.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesStock = $request->user()->can(Permission::InventoryView->value);

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'name' => $this->name,
            'type' => $this->type,
            'track_stock' => $this->track_stock,
            'selling_price' => $this->selling_price,
            'is_active' => $this->is_active,
            'category_id' => $this->category_id,
            'category' => $this->category->name,
            'base_unit_id' => $this->base_unit_id,
            'unit' => $this->baseUnit->symbol,
            'units' => $this->units->map(fn ($pack) => [
                'unit_id' => $pack->unit_id,
                'symbol' => $pack->unit->symbol,
                'factor' => $pack->factor,
                'selling_price' => $pack->selling_price,
            ]),
            'stock' => $this->when($seesStock && $this->track_stock, fn () => [
                'quantity' => $this->inventoryBalance->quantity ?? '0.000',
                'average_cost' => $this->inventoryBalance->average_cost ?? '0.0000',
                'total_value' => $this->inventoryBalance->total_value ?? '0.00',
            ]),
        ];
    }
}
