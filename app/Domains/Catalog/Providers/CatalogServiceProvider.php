<?php

namespace App\Domains\Catalog\Providers;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\PriceList;
use App\Domains\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class CatalogServiceProvider extends ServiceProvider
{
    /** Names stored in the production rows: they must not follow a class that moves. */
    private const MORPH_MAP = [
        'App\Models\Category' => Category::class,
        'App\Models\PriceList' => PriceList::class,
        'App\Models\Product' => Product::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);
    }
}
