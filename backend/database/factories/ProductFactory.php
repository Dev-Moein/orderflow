<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'shop_id' => Shop::query()->value('id') ?? 1,
            'name' => fake()->words(3, true),
            'sku' => fake()->optional()->bothify('SKU-####'),
            'price' => fake()->numberBetween(10000, 5000000),
            'description' => fake()->optional()->sentence(),
            'is_active' => true,
        ];
    }
}
