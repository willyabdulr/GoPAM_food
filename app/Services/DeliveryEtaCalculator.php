<?php

namespace App\Services;

use App\Models\Restaurant;

class DeliveryEtaCalculator
{
    /**
     * @return array{eta_minute: int, eta_latest: int, distance_km: float, queue_orders: int}
     */
    public function estimate(
        Restaurant $restaurant,
        ?float $destinationLatitude,
        ?float $destinationLongitude,
    ): array {
        $queueOrders = $restaurant->orders()
            ->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup'])
            ->count();
        $distanceKm = $this->distanceInKilometers(
            $restaurant->latitude === null ? null : (float) $restaurant->latitude,
            $restaurant->longitude === null ? null : (float) $restaurant->longitude,
            $destinationLatitude,
            $destinationLongitude,
        );
        $distanceKm *= max(1.0, (float) config('services.gopam_delivery.route_factor', 1.25));
        $queueMinutes = min($queueOrders * max(2, (int) ceil($restaurant->prep_time_minutes / 8)), 30);
        $travelMinutes = max(6, (int) ceil($distanceKm * 3));
        $etaMinute = min($restaurant->prep_time_minutes + $queueMinutes + $travelMinutes, 120);

        return [
            'eta_minute' => $etaMinute,
            'eta_latest' => min($etaMinute + max(5, min(10, (int) ceil($distanceKm))), 130),
            'distance_km' => round($distanceKm, 1),
            'queue_orders' => $queueOrders,
        ];
    }

    private function distanceInKilometers(
        ?float $originLatitude,
        ?float $originLongitude,
        ?float $destinationLatitude,
        ?float $destinationLongitude,
    ): float {
        if (
            $originLatitude === null
            || $originLongitude === null
            || $destinationLatitude === null
            || $destinationLongitude === null
        ) {
            return 2.5;
        }

        $latitudeDifference = deg2rad($destinationLatitude - $originLatitude);
        $longitudeDifference = deg2rad($destinationLongitude - $originLongitude);
        $a = sin($latitudeDifference / 2) ** 2
            + cos(deg2rad($originLatitude))
            * cos(deg2rad($destinationLatitude))
            * sin($longitudeDifference / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
