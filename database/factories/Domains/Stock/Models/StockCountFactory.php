<?php

namespace Database\Factories\Domains\Stock\Models;

use App\Domains\Register\Models\Season;
use App\Domains\Stock\Enums\StockCountType;
use App\Domains\Stock\Models\StockCount;
use App\Domains\Stock\Models\StockLocation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
class StockCountFactory extends Factory
{
    protected $model = StockCount::class;

    public function definition(): array
    {
        return [
            'season_id' => Season::factory(),
            'stock_location_id' => StockLocation::factory(),
            'type' => fake()->randomElement(StockCountType::cases()),
            'status' => fake()->randomElement(['pending', 'in_progress', 'completed']),
            'completed_at' => null,
        ];
    }

    public function initial(): static
    {
        return $this->state(fn () => ['type' => StockCountType::Initial]);
    }

    public function adjustment(): static
    {
        return $this->state(fn () => ['type' => StockCountType::Adjustment]);
    }

    public function final(): static
    {
        return $this->state(fn () => ['type' => StockCountType::Final]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => 'completed',
            'completed_at' => fake()->dateTimeThisYear(),
        ]);
    }
}
