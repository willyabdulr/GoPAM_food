<?php

namespace Database\Factories;

use App\Models\FoodOrder;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<FoodOrder>
 */
class FoodOrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'restaurant_id' => Restaurant::factory(),
            'code' => 'GP-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
            'customer_name' => fake()->name(),
            'customer_phone' => fake()->phoneNumber(),
            'delivery_address' => fake()->address(),
            'customer_note' => null,
            'item_subtotal' => 32000,
            'delivery_fee' => 6000,
            'service_fee' => 2000,
            'discount_amount' => 0,
            'grand_total' => 40000,
            'eta_minute' => 25,
            'eta_latest' => 35,
            'status' => 'confirmed',
            'payment_method' => 'qris',
            'payment_status' => 'paid',
        ];
    }
}
