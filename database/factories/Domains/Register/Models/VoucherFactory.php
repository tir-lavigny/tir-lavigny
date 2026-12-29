<?php

namespace Database\Factories\Domains\Register\Models;

use App\Domains\Catalog\Models\Product;
use App\Domains\Register\Models\Season;
use App\Domains\Register\Models\Voucher;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Voucher>
 */
class VoucherFactory extends Factory
{
    protected $model = Voucher::class;

    public function definition(): array
    {
        return [
            'discount_percent' => fake()->randomElement([5, 10, 15, 20, null]),
            'discount_fixed_cents' => fn (array $attributes) => $attributes['discount_percent'] === null
                ? fake()->numberBetween(100, 1000)
                : null,
            'product_id' => Product::factory(),
            'season_id' => Season::factory(),
            'member_id' => Member::factory(),
        ];
    }

    public function percent(): static
    {
        return $this->state(fn () => [
            'discount_percent' => fake()->randomElement([5, 10, 15, 20]),
            'discount_fixed_cents' => null,
        ]);
    }

    public function fixed(): static
    {
        return $this->state(fn () => [
            'discount_percent' => null,
            'discount_fixed_cents' => fake()->numberBetween(100, 1000),
        ]);
    }
}
