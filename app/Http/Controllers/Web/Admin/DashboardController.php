<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Courier;
use App\Models\CourierPayout;
use App\Models\FoodOrder;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\RestaurantPayout;
use App\Models\User;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $activeOrders = ['confirmed', 'preparing', 'ready_for_pickup', 'picked_up'];

        return view('admin.dashboard', [
            'summary' => [
                'accounts' => User::query()->count(),
                'activeAccounts' => User::query()->where('is_active', true)->count(),
                'restaurants' => Restaurant::query()->count(),
                'couriers' => Courier::query()->count(),
                'ordersToday' => FoodOrder::query()->whereDate('created_at', today())->count(),
                'activeOrders' => FoodOrder::query()->whereIn('status', $activeOrders)->count(),
                'paidTotal' => (int) Payment::query()->where('status', 'paid')->sum('amount'),
                'pendingPayouts' => RestaurantPayout::query()->where('status', 'processing')->count()
                    + CourierPayout::query()->where('status', 'processing')->count(),
            ],
            'orders' => FoodOrder::query()
                ->with(['customer', 'restaurant', 'courier.user', 'payment'])
                ->latest('id')
                ->limit(8)
                ->get(),
            'activities' => AdminActivityLog::query()->with('actor')->latest('id')->limit(8)->get(),
        ]);
    }
}
