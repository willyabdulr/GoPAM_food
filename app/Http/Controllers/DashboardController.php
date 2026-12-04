<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use App\Services\RestaurantWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, RestaurantWalletService $walletService): View
    {
        $restaurant = $this->ownedRestaurant($request);
        $orders = $restaurant->orders();
        $walletSummary = $walletService->summary($restaurant);
        $fromDate = today()->subDays(6);
        $dailyTotals = $walletService->dailyReceivedTotals($restaurant, $fromDate->toDateString(), today()->toDateString());
        $dailyRevenue = collect(range(6, 0))->map(function (int $daysAgo) use ($dailyTotals): array {
            $date = today()->subDays($daysAgo);

            return [
                'label' => $date->locale('id')->translatedFormat('d M'),
                'value' => $dailyTotals[$date->toDateString()] ?? 0,
            ];
        });
        $popularItems = $restaurant->menuItems()
            ->withSum([
                'orderItems as units_sold' => fn ($query) => $query->whereHas(
                    'order',
                    fn ($ordersQuery) => $ordersQuery->where('created_at', '>=', now()->subDays(7))
                        ->where('status', '!=', 'cancelled')
                ),
            ], 'quantity')
            ->orderByDesc('units_sold')
            ->limit(3)
            ->get();

        return view('dashboard.index', [
            'restaurant' => $restaurant,
            'todayRevenue' => $walletSummary['today_received_total'],
            'totalReceived' => $walletSummary['total_received'],
            'availableBalance' => $walletSummary['available_balance'],
            'todayOrders' => (clone $orders)->whereDate('created_at', today())->count(),
            'activeOrders' => (clone $orders)->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup', 'picked_up'])->count(),
            'recentOrders' => (clone $orders)->with(['customer', 'items'])->latest('id')->limit(5)->get(),
            'popularItems' => $popularItems,
            'dailyRevenue' => $dailyRevenue,
            'dailyProfitLoss' => collect($walletService->dailyProfitLoss($restaurant)),
        ]);
    }

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
