<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Exceptions\StockCountAlreadyCompleted;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * Brings the stock to the counted quantities, whatever was sold since the count was created.
 */
class CompleteStockCount
{
    public function __construct(
        private readonly StockLedger $stockLedger,
        private readonly StockLevels $stockLevels,
    ) {}

    /**
     * @param  array<int, int>  $countedQuantities  Counted quantity by product id
     */
    public function execute(StockCount $count, array $countedQuantities): StockCount
    {
        $adjustedLines = 0;
        $totalDifference = 0;

        DB::transaction(function () use ($count, $countedQuantities, &$adjustedLines, &$totalDifference): void {
            $location = StockLocation::query()->lockForUpdate()->findOrFail($count->stock_location_id);
            $count->refresh();

            if ($count->status === 'completed') {
                throw StockCountAlreadyCompleted::for($count);
            }

            foreach ($count->stockCountLines as $line) {
                $countedQuantity = $countedQuantities[$line->product_id]
                    ?? throw new LogicException("Stock count line for product #{$line->product_id} has not been counted yet.");
                $currentStock = $this->stockLevels->forProduct($line->product, $location);
                $difference = $countedQuantity - $currentStock;

                $line->update(['expected_quantity' => $currentStock, 'counted_quantity' => $countedQuantity]);

                if ($difference !== 0) {
                    $this->stockLedger->record(
                        product: $line->product,
                        location: $location,
                        quantity: $difference,
                        type: StockMovementType::Adjustment,
                        reference: $count,
                        seasonId: $count->season_id,
                    );

                    $adjustedLines++;
                    $totalDifference += $difference;
                }
            }

            $count->update([
                'status' => 'completed',
                'completed_at' => now(),
            ]);
        });

        Log::info('Stock count completed', [
            'stock_count_id' => $count->id,
            'season_id' => $count->season_id,
            'stock_location_id' => $count->stock_location_id,
            'line_count' => $count->stockCountLines->count(),
            'adjusted_lines' => $adjustedLines,
            'total_difference' => $totalDifference,
        ]);

        return $count;
    }
}
