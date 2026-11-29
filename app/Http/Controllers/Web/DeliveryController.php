<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Services\DeliveryTrackingSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $restaurant = Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
        $activeOrder = $restaurant->orders()
            ->whereIn('status', ['ready_for_pickup', 'picked_up'])
            ->with(['restaurant', 'customer', 'items', 'courier', 'events'])
            ->latest('id')->first();

        return view('delivery.index', [
            'restaurant' => $restaurant,
            'activeOrder' => $activeOrder,
            'trackingSnapshot' => $activeOrder === null ? null : app(DeliveryTrackingSnapshot::class)->for($activeOrder),
            'recentDeliveries' => $restaurant->orders()
                ->whereIn('status', ['delivered', 'cancelled'])
                ->with(['customer', 'courier'])
                ->latest('id')->limit(5)->get(),
        ]);
    }
}
