<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Catalog\Models\Product;
use App\Domains\Stock\Enums\StockMovementType;
use App\Domains\Stock\Exceptions\StockTransferInsufficientStock;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockTransfer;
use App\Domains\Stock\Models\StockTransferLine;
use App\Domains\Stock\Services\StockLedger;
use App\Domains\Stock\Services\StockLevels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

class CreateStockTransfer
{
    public function __construct(
        private readonly StockLedger $stockLedger,
        private readonly StockLevels $stockLevels,
    ) {}

    /**
     * @param  Collection<int, array{product_id: int, quantity: int}>  $items
     */
    public function execute(
        ?int $seasonId,
        StockLocation $fromLocation,
        StockLocation $toLocation,
        Collection $items,
        ?string $reason = null,
    ): StockTransfer {
        if ($fromLocation->id === $toLocation->id) {
            throw new LogicException('Source and destination locations must be different.');
        }

        if (! $fromLocation->active) {
            throw new LogicException('Transfer cannot originate from an inactive location.');
        }

        if (! $toLocation->active) {
            throw new LogicException('Transfer cannot be sent to an inactive location.');
        }

        $productIds = $items->pluck('product_id');
        $uniqueProductIds = $productIds->unique();

        if ($productIds->count() !== $uniqueProductIds->count()) {
            throw new LogicException('Transfer contains duplicate products.');
        }

        $products = Product::whereIn('id', $productIds)->get();

        if ($products->count() !== $productIds->count()) {
            throw new LogicException('Transfer references products that do not exist.');
        }

        foreach ($items as $item) {
            if ($item['quantity'] <= 0) {
                throw new LogicException('Transfer quantities must be greater than zero.');
            }

            $product = $products->firstWhere('id', $item['product_id']);

            if (! $product->is_stockable) {
                throw new LogicException("Product #{$item['product_id']} is not stockable.");
            }
        }

        $transfer = DB::transaction(function () use ($seasonId, $fromLocation, $toLocation, $items, $reason, $products) {
            StockLocation::whereKey([$fromLocation->id, $toLocation->id])->orderBy('id')->lockForUpdate()->get();

            foreach ($items as $item) {
                $product = $products->firstWhere('id', $item['product_id']);
                $currentStock = $this->stockLevels->forProduct($product, $fromLocation);

                if ($currentStock < $item['quantity']) {
                    throw new StockTransferInsufficientStock(
                        product: $product,
                        available: $currentStock,
                        requested: $item['quantity'],
                    );
                }
            }

            $transfer = StockTransfer::create([
                'from_location_id' => $fromLocation->id,
                'to_location_id' => $toLocation->id,
                'season_id' => $seasonId,
                'reason' => $reason,
            ]);

            foreach ($items as $item) {
                $product = $products->firstWhere('id', $item['product_id']);

                StockTransferLine::create([
                    'stock_transfer_id' => $transfer->id,
                    'product_id' => $item['product_id'],
                    'quantity' => $item['quantity'],
                ]);

                $this->stockLedger->record(
                    product: $product,
                    location: $fromLocation,
                    quantity: -$item['quantity'],
                    type: StockMovementType::Transfer,
                    reference: $transfer,
                    seasonId: $seasonId,
                    reason: $reason,
                );

                $this->stockLedger->record(
                    product: $product,
                    location: $toLocation,
                    quantity: $item['quantity'],
                    type: StockMovementType::Transfer,
                    reference: $transfer,
                    seasonId: $seasonId,
                    reason: $reason,
                );
            }

            return $transfer;
        });

        Log::info('Stock transfer created', [
            'stock_transfer_id' => $transfer->id,
            'season_id' => $seasonId,
            'from_location_id' => $fromLocation->id,
            'to_location_id' => $toLocation->id,
            'line_count' => $items->count(),
            'total_quantity' => $items->sum('quantity'),
        ]);

        return $transfer;
    }
}
