<?php

namespace Database\Factories;

use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'restaurant_owner']),
            'name' => fake()->company().' Kitchen',
            'slug' => Str::slug(fake()->unique()->company()),
            'description' => fake()->sentence(),
            'address' => fake()->streetAddress(),
            'city' => 'Bandung',
            'phone' => fake()->phoneNumber(),
            'rating' => fake()->randomFloat(1, 4, 5),
            'prep_time_minutes' => fake()->numberBetween(15, 40),
            'is_open' => true,
        ];
    }
}
