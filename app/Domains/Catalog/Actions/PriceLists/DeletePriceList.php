<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Support\Facades\Log;

class DeletePriceList
{
    public function execute(PriceList $list): void
    {
        $list->delete();

        Log::info('Price list deleted', [
            'price_list_id' => $list->id,
        ]);
    }
}
