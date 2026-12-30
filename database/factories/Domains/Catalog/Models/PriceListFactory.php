<?php

namespace Database\Factories\Domains\Catalog\Models;

use App\Domains\Catalog\Models\PriceList;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceList>
 */
class PriceListFactory extends Factory
{
    protected $model = PriceList::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'notes' => null,
            'is_active' => false,
            'last_applied_at' => null,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['is_active' => true]);
    }
}
