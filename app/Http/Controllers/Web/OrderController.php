<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\Restaurant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request): View
    {
        $restaurant = $this->ownedRestaurant($request);
        $search = $request->string('q')->trim()->toString();
        $status = $request->string('status')->toString();
        $allowedStatuses = ['awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup', 'picked_up', 'delivered', 'cancelled'];

        return view('orders.index', [
            'restaurant' => $restaurant,
            'orders' => $restaurant->orders()
                ->with(['customer', 'items', 'courier'])
                ->when($search !== '', fn ($query) => $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->where('code', 'like', '%'.$search.'%')
                        ->orWhere('customer_name', 'like', '%'.$search.'%');
                }))
                ->when(in_array($status, $allowedStatuses, true), fn ($query) => $query->where('status', $status))
                ->latest('id')
                ->paginate(12)
                ->withQueryString(),
            'currentStatus' => $status,
        ]);
    }

    public function updateStatus(Request $request, FoodOrder $foodOrder): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['preparing', 'ready_for_pickup'])]]);
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($foodOrder->restaurant_id === $restaurant->id, 404);
        $nextStatus = $data['status'];
        $allowedNextStatuses = ['confirmed' => 'preparing', 'preparing' => 'ready_for_pickup'];

        if (($allowedNextStatuses[$foodOrder->status] ?? null) !== $nextStatus) {
            return back()->with('error', 'Status pesanan sudah berubah atau belum bisa dilanjutkan.');
        }

        $foodOrder->forceFill([
            'status' => $nextStatus,
            'preparing_at' => $nextStatus === 'preparing' ? now() : $foodOrder->preparing_at,
        ])->save();
        OrderEvent::query()->create([
            'food_order_id' => $foodOrder->id,
            'user_id' => $request->user()->id,
            'status' => $nextStatus,
            'title' => $nextStatus === 'preparing' ? 'Dapur mulai memasak' : 'Pesanan siap dijemput kurir',
            'description' => 'Pembaruan dari ruang kerja restoran.',
        ]);

        return back()->with('success', 'Status pesanan berhasil diperbarui.');
    }

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
