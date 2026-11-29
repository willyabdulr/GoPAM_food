<?php

namespace Database\Factories;

use App\Models\Courier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Courier>
 */
class CourierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->state(['role' => 'courier']),
            'name' => fake()->name(),
            'phone' => fake()->phoneNumber(),
            'vehicle' => 'Motor',
            'plate_number' => fake()->bothify('D #### ??'),
            'rating' => fake()->randomFloat(1, 4, 5),
            'completed_deliveries' => fake()->numberBetween(0, 1000),
            'is_available' => true,
        ];
    }
}
