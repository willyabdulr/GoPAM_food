<?php

namespace Database\Factories;

use App\Models\FoodOrder;
use App\Models\MenuItem;
use App\Models\OrderItem;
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
        return [
            'food_order_id' => FoodOrder::factory(),
            'menu_item_id' => MenuItem::factory(),
            'item_name' => fake()->words(3, true),
            'unit_price' => 32000,
            'quantity' => fake()->numberBetween(1, 3),
            'line_total' => 32000,
            'note' => null,
        ];
    }
}
