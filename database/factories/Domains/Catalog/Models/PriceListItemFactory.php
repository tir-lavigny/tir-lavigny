<?php

namespace Database\Factories\Domains\Catalog\Models;

use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\PriceListItem;
use App\Domains\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceListItem>
 */
class PriceListItemFactory extends Factory
{
    protected $model = PriceListItem::class;

    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory(),
            'product_id' => Product::factory(),
            'unit_price_cents' => fake()->numberBetween(100, 5000),
        ];
    }
}
