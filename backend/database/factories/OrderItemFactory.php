<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $unitPrice = fake()->numberBetween(10000, 500000);
        $quantity = fake()->numberBetween(1, 5);

        return [
            'order_id' => Order::query()->value('id') ?? 1,
            'product_id' => Product::query()->value('id'),
            'product_name' => fake()->words(3, true),
            'product_sku' => fake()->optional()->bothify('SKU-####'),
            'unit_price' => $unitPrice,
            'quantity' => $quantity,
            'line_total' => $unitPrice * $quantity,
        ];
    }
}
