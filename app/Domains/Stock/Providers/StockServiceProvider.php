<?php

namespace App\Domains\Stock\Providers;

use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockMovement;
use App\Domains\Stock\Models\StockSnapshot;
use App\Domains\Stock\Models\StockTransfer;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

class StockServiceProvider extends ServiceProvider
{
    /** Names stored in the production rows: they must not follow a class that moves. */
    private const MORPH_MAP = [
        'App\Models\StockCount' => StockCount::class,
        'App\Models\StockLocation' => StockLocation::class,
        'App\Models\StockMovement' => StockMovement::class,
        'App\Models\StockSnapshot' => StockSnapshot::class,
        'App\Models\StockTransfer' => StockTransfer::class,
    ];

    public function boot(): void
    {
        Relation::morphMap(self::MORPH_MAP);
    }
}
