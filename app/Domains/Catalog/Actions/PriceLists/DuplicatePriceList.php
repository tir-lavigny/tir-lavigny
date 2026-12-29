<?php

namespace App\Domains\Catalog\Actions\PriceLists;

use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\PriceListItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DuplicatePriceList
{
    public function execute(PriceList $list): PriceList
    {
        $copy = DB::transaction(function () use ($list): PriceList {
            $copy = PriceList::create([
                'name' => $this->uniqueName($list->name.' (copie)'),
                'notes' => $list->notes,
                'is_active' => false,
            ]);

            $copy->items()->createMany(
                $list->items()->get(['product_id', 'unit_price_cents'])->map(fn (PriceListItem $item): array => [
                    'product_id' => $item->product_id,
                    'unit_price_cents' => $item->unit_price_cents,
                ])->all()
            );

            return $copy;
        });

        Log::info('Price list duplicated', [
            'source_price_list_id' => $list->id,
            'price_list_id' => $copy->id,
        ]);

        return $copy;
    }

    private function uniqueName(string $base): string
    {
        $name = $base;
        $suffix = 2;

        while (PriceList::query()->where('name', $name)->exists()) {
            $name = $base.' ('.$suffix.')';
            $suffix++;
        }

        return $name;
    }
}
