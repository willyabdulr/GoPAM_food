<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ReverseGeocodingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LocationController extends Controller
{
    public function reverse(Request $request, ReverseGeocodingService $geocoder): JsonResponse
    {
        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $result = $geocoder->reverse((float) $coordinates['latitude'], (float) $coordinates['longitude']);
        if ($result === null) {
            return response()->json(['message' => 'Layanan alamat tidak memberi hasil untuk titik ini. Coba pilih titik lain.'], 503);
        }

        return response()->json(['data' => $result]);
    }
}
