<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Models\StockArchivedMovement;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Services\StockLevels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Archives the movements of a location and keeps their sum in a snapshot.
 */
class CompactStockHistory
{
    public function __construct(
        private readonly StockLevels $stockLevels,
    ) {}

    public function execute(StockLocation $location): StockSnapshot
    {
        $archivedCount = 0;

        $snapshot = DB::transaction(function () use ($location, &$archivedCount): StockSnapshot {
            // Writing a movement also locks its location, through the foreign key: none can be added until the end.
            $location->refreshForUpdate();

            $movements = StockMovement::where('stock_location_id', $location->id)->get();
            $quantities = $this->stockLevels->quantities($location);
            $stockableProductIds = Product::where('is_stockable', true)->pluck('id');

            $snapshot = StockSnapshot::create([
                'stock_location_id' => $location->id,
                'snapshot_at' => now(),
            ]);

            foreach ($quantities->keys()->merge($stockableProductIds)->unique() as $productId) {
                $snapshot->stockSnapshotLines()->create([
                    'product_id' => $productId,
                    'quantity' => $quantities->get($productId, 0),
                ]);
            }

            foreach ($movements as $movement) {
                StockArchivedMovement::create([
                    'stock_location_id' => $movement->stock_location_id,
                    'product_id' => $movement->product_id,
                    'season_id' => $movement->season_id,
                    'quantity' => $movement->quantity,
                    'type' => $movement->type,
                    'reference_type' => $movement->reference_type,
                    'reference_id' => $movement->reference_id,
                    'reason' => $movement->reason,
                    'original_created_at' => $movement->created_at,
                    'original_updated_at' => $movement->updated_at,
                ]);
            }

            $archivedCount = StockMovement::whereKey($movements->modelKeys())->delete();

            return $snapshot;
        });

        Log::info('Stock history compacted', [
            'stock_location_id' => $location->id,
            'stock_snapshot_id' => $snapshot->id,
            'archived_movements' => $archivedCount,
        ]);

        return $snapshot;
    }
}
