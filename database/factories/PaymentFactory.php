<?php

namespace Database\Factories;

use App\Models\FoodOrder;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'reference' => 'PAY-'.Str::upper(Str::random(10)),
            'method' => 'qris',
            'amount' => 40000,
            'status' => 'paid',
            'provider' => 'GoPAM Demo',
            'metadata' => ['mode' => 'simulation'],
            'paid_at' => now(),
        ];
    }
}
