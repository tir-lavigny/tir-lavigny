<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

class RecordStockLoss
{
    public function __construct(
        private readonly StockLedger $stockLedger,
    ) {}

    public function execute(
        ?int $seasonId,
        StockLocation $location,
        Product $product,
        int $quantity,
        ?string $reason = null,
    ): StockMovement {
        if (! $location->active) {
            throw new LogicException('Stock loss cannot be recorded for an inactive location.');
        }

        if (! $product->is_stockable) {
            throw new LogicException('Stock loss cannot be recorded for a non-stockable product.');
        }

        if ($quantity <= 0) {
            throw new LogicException('Stock loss quantity must be greater than zero.');
        }

        $movement = DB::transaction(function () use ($seasonId, $location, $product, $quantity, $reason) {
            return $this->stockLedger->record(
                product: $product,
                location: $location,
                quantity: -$quantity,
                type: StockMovementType::Loss,
                seasonId: $seasonId,
                reason: $reason,
            );
        });

        Log::info('Stock loss recorded', [
            'stock_movement_id' => $movement->id,
            'season_id' => $seasonId,
            'stock_location_id' => $location->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return $movement;
    }
}
