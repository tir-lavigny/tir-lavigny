<?php

namespace App\Domains\Stock\Services;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class StockLevels
{
    /**
     * Get the current stock quantity for a product at a location.
     *
     * Uses the latest snapshot (if any) as the base quantity,
     * then sums only movements created after that snapshot.
     */
    public function forProduct(Product $product, StockLocation $location): int
    {
        $snapshot = StockSnapshot::where('stock_location_id', $location->id)
            ->whereHas('stockSnapshotLines', fn ($q) => $q->where('product_id', $product->id))
            ->latest('snapshot_at')
            ->first();

        if ($snapshot) {
            $line = $snapshot->stockSnapshotLines->firstWhere('product_id', $product->id);
            $baseQuantity = $line ? $line->quantity : 0;

            // Use the snapshot's persisted created_at as the boundary.
            // Movements at or before this timestamp are captured in the
            // snapshot. Only movements after it are summed here.
            $postSnapshotQuantity = StockMovement::where('product_id', $product->id)
                ->where('stock_location_id', $location->id)
                ->where('created_at', '>', $snapshot->created_at)
                ->sum('quantity');

            return $baseQuantity + (int) $postSnapshotQuantity;
        }

        return (int) StockMovement::where('product_id', $product->id)
            ->where('stock_location_id', $location->id)
            ->sum('quantity');
    }

    /**
     * Get current stock for all stockable products at a location.
     *
     * Uses the latest snapshot (if any) as the base,
     * then sums only movements created after that snapshot.
     *
     * @return Collection<int, array{product_id: int, product: Product, quantity: int}>
     */
    public function forLocation(StockLocation $location): Collection
    {
        $latestSnapshot = StockSnapshot::where('stock_location_id', $location->id)
            ->latest('snapshot_at')
            ->first();

        $allStockable = Product::where('is_stockable', true)
            ->orderBy('name')
            ->get();

        if (! $latestSnapshot) {
            $stocks = StockMovement::where('stock_location_id', $location->id)
                ->select('product_id', DB::raw('SUM(quantity) as quantity'))
                ->groupBy('product_id')
                ->pluck('quantity', 'product_id');

            return $allStockable->map(fn (Product $product) => [
                'product_id' => $product->id,
                'product' => $product,
                'quantity' => (int) ($stocks[$product->id] ?? 0),
            ]);
        }

        $snapshotLines = $latestSnapshot->stockSnapshotLines
            ->pluck('quantity', 'product_id');

        // Use the snapshot's persisted created_at as the boundary.
        $postSnapshotStocks = StockMovement::where('stock_location_id', $location->id)
            ->where('created_at', '>', $latestSnapshot->created_at)
            ->select('product_id', DB::raw('SUM(quantity) as quantity'))
            ->groupBy('product_id')
            ->pluck('quantity', 'product_id');

        return $allStockable->map(function (Product $product) use ($snapshotLines, $postSnapshotStocks) {
            $base = (int) ($snapshotLines[$product->id] ?? 0);
            $post = (int) ($postSnapshotStocks[$product->id] ?? 0);

            return [
                'product_id' => $product->id,
                'product' => $product,
                'quantity' => $base + $post,
            ];
        });
    }
}
