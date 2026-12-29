<?php

namespace Database\Factories\Domains\Register\Models;

use App\Domains\Register\Models\Season;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Season>
 */
class SeasonFactory extends Factory
{
    protected $model = Season::class;

    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-1 year', 'now');

        return [
            'name' => fake()->year().' Season',
            'start_date' => $start,
            'end_date' => (clone $start)->modify('+3 months'),
            'initial_balance_cents' => fake()->numberBetween(0, 50000),
        ];
    }
}
