<?php

namespace App\Services;

use App\Models\Restaurant;
use Illuminate\Validation\ValidationException;

class DeliveryFeeCalculator
{
    /** @return array{distance_km: float, chargeable_distance_km: int, delivery_fee: int, courier_earning: int} */
    public function quote(
        Restaurant $restaurant,
        float $destinationLatitude,
        float $destinationLongitude,
        GeoDistanceCalculator $distanceCalculator,
    ): array {
        if ($restaurant->latitude === null || $restaurant->longitude === null) {
            throw ValidationException::withMessages([
                'restaurant' => ['Restoran belum menyimpan titik lokasi sehingga ongkos kirim belum dapat dihitung.'],
            ]);
        }

        $routeDistance = $distanceCalculator->kilometers(
            (float) $restaurant->latitude,
            (float) $restaurant->longitude,
            $destinationLatitude,
            $destinationLongitude,
        ) * max(1.0, (float) config('services.gopam_delivery.route_factor', 1.25));
        $chargeableDistance = max(1, (int) ceil($routeDistance));
        $deliveryFee = max(
            (int) config('services.gopam_delivery.minimum_fee', 6000),
            (int) config('services.gopam_delivery.base_fee', 4000)
                + $chargeableDistance * (int) config('services.gopam_delivery.per_km_fee', 2000),
        );

        return [
            'distance_km' => round($routeDistance, 1),
            'chargeable_distance_km' => $chargeableDistance,
            'delivery_fee' => $deliveryFee,
            'courier_earning' => $deliveryFee,
        ];
    }
}
