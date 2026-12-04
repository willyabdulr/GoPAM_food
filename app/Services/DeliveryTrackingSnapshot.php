<?php

namespace App\Services;

use App\Models\FoodOrder;
use Illuminate\Support\Carbon;

class DeliveryTrackingSnapshot
{
    public function __construct(private readonly GeoDistanceCalculator $distanceCalculator) {}

    /**
     * @return array{eta_remaining_minutes: ?int, estimated_arrival_at: ?string, eta_status: string, distance_to_destination_km: ?float, location_updated_at: ?string, location_is_stale: bool, destination: array{latitude: ?float, longitude: ?float, source: string}}
     */
    public function for(FoodOrder $order): array
    {
        $courier = $order->courier;
        $destination = $this->destinationCoordinates($order);
        $destinationLatitude = $destination['latitude'];
        $destinationLongitude = $destination['longitude'];
        $courierLatitude = $courier?->latitude === null ? null : (float) $courier->latitude;
        $courierLongitude = $courier?->longitude === null ? null : (float) $courier->longitude;
        $distanceToDestination = $this->distanceInKilometers(
            $courierLatitude,
            $courierLongitude,
            $destinationLatitude,
            $destinationLongitude,
        );

        $arrivalAt = $this->estimatedArrivalAt($order, $destinationLatitude, $destinationLongitude);
        $remainingMinutes = null;
        if ($order->status === 'picked_up' && $distanceToDestination !== null) {
            $remainingMinutes = max(1, (int) ceil($distanceToDestination * 3));
        } elseif ($arrivalAt !== null && ! in_array($order->status, ['delivered', 'cancelled'], true)) {
            $remainingMinutes = max(0, (int) now()->diffInMinutes($arrivalAt, false));
        }

        $etaStatus = match (true) {
            $order->status === 'delivered' && $arrivalAt !== null && $order->delivered_at?->lte($arrivalAt) => 'Tiba sesuai estimasi',
            $order->status === 'delivered' => 'Tiba melewati estimasi',
            $order->status === 'cancelled' => 'Pengantaran dibatalkan',
            $arrivalAt !== null && now()->gt($arrivalAt) => 'Melewati estimasi',
            default => 'Sesuai estimasi',
        };
        $locationUpdatedAt = $courier?->location_updated_at;
        $locationMaxAgeMinutes = max(1, (int) config('services.gopam_delivery.location_max_age_minutes', 2));

        return [
            'eta_remaining_minutes' => $remainingMinutes,
            'estimated_arrival_at' => $arrivalAt?->toIso8601String(),
            'eta_status' => $etaStatus,
            'distance_to_destination_km' => $distanceToDestination === null ? null : round($distanceToDestination, 2),
            'location_updated_at' => $locationUpdatedAt?->toIso8601String(),
            'location_is_stale' => $locationUpdatedAt === null
                || $locationUpdatedAt->lt(now()->subMinutes($locationMaxAgeMinutes)),
            'arrival_radius_meters' => max(30, (int) config('services.gopam_delivery.arrival_radius_meters', 150)),
            'destination' => $destination,
        ];
    }

    public function estimatedArrivalFor(FoodOrder $order): ?Carbon
    {
        $destination = $this->destinationCoordinates($order);

        return $this->estimatedArrivalAt($order, $destination['latitude'], $destination['longitude']);
    }

    /** @return array{latitude: ?float, longitude: ?float, source: string} */
    private function destinationCoordinates(FoodOrder $order): array
    {
        if ($order->delivery_latitude !== null && $order->delivery_longitude !== null) {
            return [
                'latitude' => (float) $order->delivery_latitude,
                'longitude' => (float) $order->delivery_longitude,
                'source' => 'customer_gps',
            ];
        }

        return ['latitude' => null, 'longitude' => null, 'source' => 'unavailable'];
    }

    private function estimatedArrivalAt(
        FoodOrder $order,
        ?float $destinationLatitude,
        ?float $destinationLongitude,
    ): ?Carbon {
        $restaurant = $order->restaurant;
        $restaurantLatitude = $restaurant?->latitude === null ? null : (float) $restaurant->latitude;
        $restaurantLongitude = $restaurant?->longitude === null ? null : (float) $restaurant->longitude;
        if ($order->picked_up_at !== null) {
            $routeDistance = $this->distanceInKilometers(
                $restaurantLatitude,
                $restaurantLongitude,
                $destinationLatitude,
                $destinationLongitude,
            );
            if ($routeDistance === null) {
                return null;
            }
            $routeDistance *= max(1.0, (float) config('services.gopam_delivery.route_factor', 1.25));

            return $order->picked_up_at->copy()->addMinutes(max(6, (int) ceil($routeDistance * 3)) + 5);
        }

        return $order->created_at?->copy()->addMinutes((int) $order->eta_latest);
    }

    private function distanceInKilometers(
        ?float $originLatitude,
        ?float $originLongitude,
        ?float $destinationLatitude,
        ?float $destinationLongitude,
    ): ?float {
        if (
            $originLatitude === null
            || $originLongitude === null
            || $destinationLatitude === null
            || $destinationLongitude === null
        ) {
            return null;
        }

        return $this->distanceCalculator->kilometers(
            $originLatitude,
            $originLongitude,
            $destinationLatitude,
            $destinationLongitude,
        );
    }
}
