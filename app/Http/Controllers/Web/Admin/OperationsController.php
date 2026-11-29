<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\CourierPayout;
use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\RestaurantPayout;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class OperationsController extends Controller
{
    private const ORDER_STATUSES = [
        'awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup',
        'picked_up', 'delivered', 'cancelled',
    ];

    public function orders(Request $request): View
    {
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();

        return view('admin.orders.index', [
            'orders' => FoodOrder::query()
                ->with(['customer', 'restaurant.owner', 'courier.user', 'payment', 'items'])
                ->when($search !== '', function ($query) use ($search): void {
                    $query->where(function ($orderQuery) use ($search): void {
                        $orderQuery->where('code', 'like', '%'.$search.'%')
                            ->orWhere('customer_name', 'like', '%'.$search.'%')
                            ->orWhereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery
                                ->where('name', 'like', '%'.$search.'%'));
                    });
                })
                ->when(in_array($status, self::ORDER_STATUSES, true), fn ($query) => $query->where('status', $status))
                ->latest('id')
                ->paginate(15)
                ->withQueryString(),
            'currentStatus' => $status,
            'statuses' => self::ORDER_STATUSES,
        ]);
    }

    public function transactions(): View
    {
        return view('admin.transactions.index', [
            'payments' => Payment::query()
                ->with(['order.restaurant', 'order.customer'])
                ->latest('id')
                ->paginate(10, ['*'], 'payments_page')
                ->withQueryString(),
            'restaurantPayouts' => RestaurantPayout::query()
                ->with('restaurant')
                ->latest('id')
                ->paginate(10, ['*'], 'restaurant_payouts_page')
                ->withQueryString(),
            'courierPayouts' => CourierPayout::query()
                ->with('courier.user')
                ->latest('id')
                ->paginate(10, ['*'], 'courier_payouts_page')
                ->withQueryString(),
        ]);
    }

    public function activity(): View
    {
        $activities = collect();

        foreach (AdminActivityLog::query()->with('actor')->latest('id')->limit(50)->get() as $log) {
            $activities->push([
                'type' => 'Administrasi',
                'description' => $log->description,
                'actor' => $log->actor?->name ?? 'Administrator dihapus',
                'reference' => $log->subject_type === User::class ? 'Akun #'.$log->subject_id : null,
                'occurred_at' => $log->created_at,
            ]);
        }

        foreach (OrderEvent::query()->with(['order.restaurant', 'actor'])->latest('id')->limit(50)->get() as $event) {
            $activities->push([
                'type' => 'Pesanan',
                'description' => $event->title.($event->description ? ' — '.$event->description : ''),
                'actor' => $event->actor?->name ?? 'Sistem',
                'reference' => $event->order?->code,
                'occurred_at' => $event->created_at,
            ]);
        }

        foreach (Payment::query()->with('order.restaurant')->latest('id')->limit(50)->get() as $payment) {
            $activities->push([
                'type' => 'Pembayaran',
                'description' => 'Pembayaran '.$payment->reference.' berstatus '.$payment->status.'.',
                'actor' => $payment->provider ?? 'Sistem',
                'reference' => $payment->order?->code,
                'occurred_at' => $payment->updated_at ?? $payment->created_at,
            ]);
        }

        foreach (RestaurantPayout::query()->with('restaurant')->latest('id')->limit(30)->get() as $payout) {
            $activities->push([
                'type' => 'Pencairan resto',
                'description' => 'Pencairan '.$payout->reference_id.' berstatus '.$payout->status.'.',
                'actor' => $payout->restaurant?->name ?? 'Restoran',
                'reference' => $payout->restaurant?->name,
                'occurred_at' => $payout->updated_at ?? $payout->created_at,
            ]);
        }

        foreach (CourierPayout::query()->with('courier.user')->latest('id')->limit(30)->get() as $payout) {
            $activities->push([
                'type' => 'Pencairan kurir',
                'description' => 'Pencairan '.$payout->reference_id.' berstatus '.$payout->status.'.',
                'actor' => $payout->courier?->user?->name ?? 'Kurir',
                'reference' => $payout->courier?->name,
                'occurred_at' => $payout->updated_at ?? $payout->created_at,
            ]);
        }

        return view('admin.activity.index', [
            'activities' => $activities
                ->sortByDesc(fn (array $activity): int => $activity['occurred_at']?->timestamp ?? 0)
                ->take(120)
                ->values(),
        ]);
    }
}
