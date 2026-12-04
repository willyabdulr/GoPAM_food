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
        $from = today()->subDays(6);
        $ordersForCharts = FoodOrder::query()
            ->whereBetween('created_at', [$from->copy()->startOfDay(), now()])
            ->get(['created_at', 'status']);
        $paymentsForCharts = Payment::query()
            ->where('status', 'paid')
            ->where('provider', '!=', 'GoPAM Demo')
            ->whereBetween('paid_at', [$from->copy()->startOfDay(), now()])
            ->get(['paid_at', 'amount']);
        $deliveriesForCharts = FoodOrder::query()
            ->where('status', 'delivered')
            ->whereNotNull('picked_up_at')
            ->whereBetween('delivered_at', [$from->copy()->startOfDay(), now()])
            ->get(['delivered_at', 'picked_up_at']);
        $dailyMetrics = collect(range(6, 0))->map(function (int $daysAgo) use ($ordersForCharts, $paymentsForCharts, $deliveriesForCharts): array {
            $date = today()->subDays($daysAgo);
            $dateText = $date->toDateString();
            $orders = $ordersForCharts->filter(fn (FoodOrder $order): bool => $order->created_at->toDateString() === $dateText);
            $payments = $paymentsForCharts->filter(fn (Payment $payment): bool => $payment->paid_at?->toDateString() === $dateText);
            $deliveries = $deliveriesForCharts->filter(fn (FoodOrder $order): bool => $order->delivered_at->toDateString() === $dateText);
            $durations = $deliveries->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));

            return [
                'date' => $dateText,
                'label' => $date->locale('id')->translatedFormat('d M'),
                'orders' => $orders->count(),
                'cancelled' => $orders->where('status', 'cancelled')->count(),
                'payments' => (int) $payments->sum('amount'),
                'delivered' => $deliveries->count(),
                'average_delivery_minutes' => $durations->isEmpty() ? null : (int) round((float) $durations->average()),
            ];
        })->values();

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
            'dailyMetrics' => $dailyMetrics,
            'activities' => AdminActivityLog::query()->with('actor')->latest('id')->limit(8)->get(),
        ]);
    }
}
