<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncPriceListProducts
{
    /**
     * @return array{added: int, removed: int}
     */
    public function execute(PriceList $list): array
    {
        $result = DB::transaction(function () use ($list): array {
            $removed = 0;

            foreach ($list->itemsWithDeletedProducts() as $item) {
                if ($item->product === null || $item->product->trashed()) {
                    $item->delete();
                    $removed++;
                }
            }

            $existingProductIds = $list->items()->pluck('product_id')->all();
            $added = 0;

            Product::query()
                ->whereNotIn('id', $existingProductIds)
                ->get()
                ->each(function (Product $product) use ($list, &$added): void {
                    $list->items()->create([
                        'product_id' => $product->id,
                        'unit_price_cents' => $product->unit_price_cents,
                    ]);
                    $added++;
                });

            return ['added' => $added, 'removed' => $removed];
        });

        Log::info('Price list updated from catalog', [
            'price_list_id' => $list->id,
            'added' => $result['added'],
            'removed' => $result['removed'],
        ]);

        return $result;
    }
}
