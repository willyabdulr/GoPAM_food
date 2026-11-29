<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\ReverseGeocodingService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class RestaurantProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', ['restaurant' => $this->ownedRestaurant($request)]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $this->ownedRestaurant($request)->forceFill($data)->save();

        return redirect()->route('profile.edit')->with('success', 'Alamat dan lokasi restoran berhasil diperbarui.');
    }

    public function reverseAddress(Request $request, ReverseGeocodingService $geocoder)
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

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
