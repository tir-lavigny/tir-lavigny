<?php

namespace Database\Factories\Domains\Stock\Models;

use App\Domains\Stock\Models\StockLocation;
use App\Domains\Stock\Models\StockSnapshot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockSnapshot>
 */
class StockSnapshotFactory extends Factory
{
    protected $model = StockSnapshot::class;

    public function definition(): array
    {
        return [
            'stock_location_id' => StockLocation::factory(),
            'snapshot_at' => now(),
        ];
    }
}
