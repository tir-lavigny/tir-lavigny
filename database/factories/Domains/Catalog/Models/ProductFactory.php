<?php

namespace Database\Factories\Domains\Catalog\Models;

use App\Domains\Catalog\Models\Category;
use App\Domains\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true),
            'picture' => null,
            'unit_price_cents' => fake()->numberBetween(100, 5000),
            'allows_custom_price' => false,
            'category_id' => Category::factory(),
            'is_stockable' => true,
        ];
    }

    public function allowsCustomPrice(): static
    {
        return $this->state(fn () => ['allows_custom_price' => true]);
    }
}
