<?php

namespace App\Domains\Stock\Actions;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockCountLine;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Services\StockService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;

class CreateStockCount
{
    public function __construct(
        private readonly StockService $stockService,
    ) {}

    /**
     * @param  Collection<int, Product>  $products
     */
    public function execute(
        ?Season $season,
        StockLocation $location,
        StockCountType $type,
        Collection $products,
    ): StockCount {
        if (! $location->active) {
            throw new LogicException('Stock count cannot be created for an inactive location.');
        }

        $stockableProducts = $products->filter(fn (Product $product) => $product->is_stockable);

        $count = DB::transaction(function () use ($season, $location, $type, $stockableProducts) {
            $count = StockCount::create([
                'season_id' => $season?->id,
                'stock_location_id' => $location->id,
                'type' => $type,
                'status' => 'pending',
            ]);

            foreach ($stockableProducts as $product) {
                StockCountLine::create([
                    'stock_count_id' => $count->id,
                    'product_id' => $product->id,
                    'expected_quantity' => $this->stockService->getStockForProduct($product, $location),
                    'counted_quantity' => null,
                ]);
            }

            return $count;
        });

        Log::info('Stock count created', [
            'stock_count_id' => $count->id,
            'season_id' => $season?->id,
            'stock_location_id' => $location->id,
            'type' => $type->value,
            'line_count' => $stockableProducts->count(),
        ]);

        return $count;
    }
}
