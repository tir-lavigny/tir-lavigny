<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class UpdatePriceList
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(PriceList $list, array $data): PriceList
    {
        DB::transaction(function () use ($list, $data): void {
            $list->update([
                'name' => $data['name'],
                'notes' => $data['notes'] ?? null,
            ]);

            $list->items()->delete();
            $list->items()->createMany($data['items']);
        });

        Log::info('Price list updated', [
            'price_list_id' => $list->id,
            'item_count' => count($data['items']),
        ]);

        return $list;
    }
}
