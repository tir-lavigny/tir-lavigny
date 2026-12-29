<?php

namespace Database\Factories\Domains\Catalog\Models;

use App\Domains\Catalog\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->word(),
            'is_restricted' => false,
        ];
    }

    public function restricted(): static
    {
        return $this->state(fn () => ['is_restricted' => true]);
    }
}
