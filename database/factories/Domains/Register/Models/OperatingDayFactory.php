<?php

namespace Database\Factories\Domains\Register\Models;

use App\Domains\Register\Models\OperatingDay;
use App\Domains\Register\Models\Season;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OperatingDay>
 */
class OperatingDayFactory extends Factory
{
    protected $model = OperatingDay::class;

    public function definition(): array
    {
        $date = now()->subDays(fake()->unique()->numberBetween(0, 365));

        return [
            'date' => $date,
            'started_at' => $date,
            'closed_at' => null,
            'season_id' => Season::factory(),
            'cash_remark' => null,
            'total_cash_cents' => 0,
            'total_twint_cents' => 0,
        ];
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'closed_at' => (clone $attributes['started_at'])->modify('+8 hours'),
            'closing_balance' => fake()->randomFloat(2, 50, 500),
        ]);
    }
}
