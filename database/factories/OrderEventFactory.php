<?php

namespace Database\Factories;

use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderEvent>
 */
class OrderEventFactory extends Factory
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
            'user_id' => User::factory(),
            'status' => 'confirmed',
            'title' => 'Pembayaran dikonfirmasi',
            'description' => fake()->sentence(),
        ];
    }
}
