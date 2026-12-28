<?php

namespace App\Services;

use App\Enums\Permission;
use App\Enums\PriceType;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductPriceHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductService
{
    public function __construct(private InventoryService $inventory, private AccessGuard $access) {}

    /**
     * @param  array<string, mixed>  $data  Product columns plus an optional list of pack units.
     */
    public function save(User $actor, array $data, ?Product $product = null): Product
    {
        return DB::transaction(function () use ($actor, $data, $product): Product {
            $product = $product ? Product::lockForUpdate()->findOrFail($product->id) : new Product;
            $packs = collect($data['units'] ?? [])->keyBy('unit_id');
            unset($data['units']);

            $previousPrices = $this->prices($product);
            $product->fill([...$data, 'track_stock' => $data['type'] !== ProductType::MenuItem->value]);

            if ($product->exists && $product->isDirty(['type', 'base_unit_id']) && $product->stockMovements()->exists()) {
                throw ValidationException::withMessages(['type' => 'Type and base unit cannot change after stock has moved.']);
            }

            if ($packs->has($product->base_unit_id)) {
                throw ValidationException::withMessages(['units' => 'A pack unit must differ from the base unit.']);
            }

            $product->save();

            $product->units()->whereNotIn('unit_id', $packs->keys())->delete();

            foreach ($packs as $unitId => $pack) {
                $product->units()->updateOrCreate(['unit_id' => $unitId], [
                    'factor' => $pack['factor'],
                    'selling_price' => $pack['selling_price'] ?? null,
                ]);
            }

            $this->recordPriceChanges($actor, $product, $previousPrices);
            $this->access->audit($actor, $product, $product->wasRecentlyCreated ? 'product.created' : 'product.updated',
                new: $product->only(['sku', 'name', 'type', 'selling_price']));

            return $product->refresh();
        }, 3);
    }

    public function archive(User $actor, Product $product): void
    {
        DB::transaction(function () use ($actor, $product): void {
            if ($product->track_stock && bccomp($this->inventory->lockBalance($product)->quantity, '0', 3) !== 0) {
                throw ValidationException::withMessages(['product' => 'Bring the stock to zero before archiving.']);
            }

            $product->delete();
            $this->access->audit($actor, $product, 'product.archived');
        });
    }

    /**
     * Selling prices keyed by unit id.
     *
     * @return array<int, string>
     */
    private function prices(Product $product): array
    {
        if (! $product->exists) {
            return [];
        }

        return $product->units()->whereNotNull('selling_price')->pluck('selling_price', 'unit_id')->all()
            + [$product->base_unit_id => $product->selling_price];
    }

    /**
     * @param  array<int, string>  $previous
     */
    private function recordPriceChanges(User $actor, Product $product, array $previous): void
    {
        $current = $this->prices($product->refresh());
        $changed = array_filter($current, fn (string $price, int $unit): bool => bccomp($price, $previous[$unit] ?? '0', 2) !== 0, ARRAY_FILTER_USE_BOTH);
        $removed = array_diff_key($previous, $current);

        // Throwing here rolls the whole save back.
        if (($changed || $removed) && ! $actor->can(Permission::ProductsManagePrices->value)) {
            $this->access->ensureHolds($actor, Permission::ProductsManagePrices);
        }

        foreach ($changed as $unitId => $price) {
            ProductPriceHistory::create([
                'product_id' => $product->id,
                'price_type' => PriceType::Selling,
                'unit_id' => $unitId,
                'price' => $price,
                'changed_by' => $actor->id,
                'effective_at' => now(),
            ]);
        }
    }
}
