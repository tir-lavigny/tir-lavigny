<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CreatePriceList
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data): PriceList
    {
        $list = DB::transaction(function () use ($data): PriceList {
            $list = PriceList::create([
                'name' => $data['name'],
                'notes' => $data['notes'] ?? null,
            ]);

            $list->items()->createMany($data['items']);

            return $list;
        });

        Log::info('Price list created', [
            'price_list_id' => $list->id,
            'item_count' => count($data['items']),
        ]);

        return $list;
    }
}
