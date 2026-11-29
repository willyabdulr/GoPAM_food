<?php

namespace App\Services;

class GeoDistanceCalculator
{
    public function kilometers(float $originLatitude, float $originLongitude, float $destinationLatitude, float $destinationLongitude): float
    {
        $latitudeDifference = deg2rad($destinationLatitude - $originLatitude);
        $longitudeDifference = deg2rad($destinationLongitude - $originLongitude);
        $a = sin($latitudeDifference / 2) ** 2
            + cos(deg2rad($originLatitude))
            * cos(deg2rad($destinationLatitude))
            * sin($longitudeDifference / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
