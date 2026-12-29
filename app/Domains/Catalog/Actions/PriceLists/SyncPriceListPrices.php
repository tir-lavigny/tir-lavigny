<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SyncPriceListPrices
{
    /**
     * @return array{updated: int, skipped: int}
     */
    public function execute(PriceList $list): array
    {
        $result = DB::transaction(function () use ($list): array {
            $updated = 0;
            $skipped = 0;

            foreach ($list->itemsWithDeletedProducts() as $item) {
                $product = $item->product;

                if (! $product || $product->trashed()) {
                    $skipped++;

                    continue;
                }

                if ($item->unit_price_cents !== $product->unit_price_cents) {
                    $item->update(['unit_price_cents' => $product->unit_price_cents]);
                    $updated++;
                }
            }

            return ['updated' => $updated, 'skipped' => $skipped];
        });

        Log::info('Price list prices synced', [
            'price_list_id' => $list->id,
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ]);

        return $result;
    }
}
