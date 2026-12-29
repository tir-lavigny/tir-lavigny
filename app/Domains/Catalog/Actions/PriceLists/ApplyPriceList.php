<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ApplyPriceList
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

                if (! $product || $product->trashed() || $product->isCorrection()) {
                    $skipped++;

                    continue;
                }

                if ($product->unit_price_cents !== $item->unit_price_cents) {
                    $product->update(['unit_price_cents' => $item->unit_price_cents]);
                    $updated++;
                }
            }

            PriceList::query()
                ->where('is_active', true)
                ->whereKeyNot($list->id)
                ->get()
                ->each(fn (PriceList $active): bool => $active->update(['is_active' => false]));

            $list->update(['is_active' => true, 'last_applied_at' => now()]);

            return ['updated' => $updated, 'skipped' => $skipped];
        });

        Log::info('Price list applied', [
            'price_list_id' => $list->id,
            'updated' => $result['updated'],
            'skipped' => $result['skipped'],
        ]);

        return $result;
    }
}
