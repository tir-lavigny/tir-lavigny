<?php

namespace App\Domains\Stock\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Models\StockSnapshotLine;
use Illuminate\Support\Collection;

/**
 * The stock is the last snapshot plus every movement still in the table: a compaction archives the movements it counted.
 */
class StockLevels
{
    public function forProduct(Product $product, StockLocation $location): int
    {
        return $this->quantities($location, $product)->get($product->id, 0);
    }

    /**
     * @return Collection<int, array{product_id: int, product: Product, quantity: int}>
     */
    public function forLocation(StockLocation $location): Collection
    {
        $quantities = $this->quantities($location);

        return Product::where('is_stockable', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => [
                'product_id' => $product->id,
                'product' => $product,
                'quantity' => $quantities->get($product->id, 0),
            ]);
    }

    /**
     * @return Collection<int, int> Quantity by product id, including the products that are no longer stockable.
     */
    public function quantities(StockLocation $location, ?Product $product = null): Collection
    {
        $snapshotLines = StockSnapshotLine::query()
            ->where('stock_snapshot_id', StockSnapshot::where('stock_location_id', $location->id)->max('id'))
            ->when($product, fn ($query) => $query->where('product_id', $product->id))
            ->pluck('quantity', 'product_id');

        $movements = StockMovement::query()
            ->where('stock_location_id', $location->id)
            ->when($product, fn ($query) => $query->where('product_id', $product->id))
            ->selectRaw('product_id, SUM(quantity) as quantity')
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id');

        return $snapshotLines->keys()
            ->merge($movements->keys())
            ->unique()
            ->mapWithKeys(fn (int $productId) => [
                $productId => (int) $snapshotLines->get($productId, 0) + (int) $movements->get($productId, 0),
            ]);
    }
}
