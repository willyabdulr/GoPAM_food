<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'name' => fake()->words(3, true),
            'category' => 'Makanan utama',
            'description' => fake()->sentence(),
            'price' => fake()->numberBetween(18000, 65000),
            'stock' => fake()->numberBetween(0, 30),
            'image_url' => null,
            'badge' => null,
            'is_spicy' => false,
            'is_available' => true,
        ];
    }
}
