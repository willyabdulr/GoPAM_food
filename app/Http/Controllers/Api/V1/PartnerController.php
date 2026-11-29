<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreMenuItemRequest;
use App\Http\Resources\Api\V1\MenuItemResource;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\FoodOrder;
use App\Models\MenuItem;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Services\RestaurantWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartnerController extends Controller
{
    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profileData($this->ownedRestaurant($request))]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'address' => ['required', 'string', 'max:1000'],
            'city' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $restaurant = $this->ownedRestaurant($request);
        $restaurant->forceFill($data)->save();

        return response()->json(['data' => $this->profileData($restaurant->refresh())]);
    }

    public function dashboard(Request $request, RestaurantWalletService $walletService): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        $orders = $restaurant->orders();
        $walletSummary = $walletService->summary($restaurant);
        $recentOrders = (clone $orders)->with(['customer', 'items'])->latest('id')->limit(5)->get();

        return response()->json([
            'data' => [
                'restaurant' => ['id' => $restaurant->id, 'name' => $restaurant->name, 'is_open' => $restaurant->is_open],
                'today_revenue' => $walletSummary['today_received_total'],
                'total_received' => $walletSummary['total_received'],
                'available_balance' => $walletSummary['available_balance'],
                'today_orders' => (clone $orders)->whereDate('created_at', today())->count(),
                'active_orders' => (clone $orders)->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup', 'picked_up'])->count(),
                'menu_items' => $restaurant->menuItems()->count(),
                'recent_orders' => OrderResource::collection($recentOrders),
            ],
        ]);
    }

    public function orders(Request $request): JsonResponse
    {
        $status = $request->query('status');

        $orders = $this->ownedRestaurant($request)->orders()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with(['restaurant', 'customer', 'items', 'courier', 'events'])
            ->latest('id')
            ->paginate(20);

        return OrderResource::collection($orders)->response();
    }

    public function transactions(Request $request, RestaurantWalletService $walletService): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        $payments = Payment::query()
            ->whereHas('order', fn ($query) => $query->where('restaurant_id', $restaurant->id))
            ->with('order')
            ->latest('id');

        return response()->json([
            'data' => [
                'today_revenue' => $walletService->summary($restaurant)['today_received_total'],
                'pending_payments' => (clone $payments)->where('status', 'pending')->count(),
                'payments' => (clone $payments)->limit(30)->get()->map(fn (Payment $payment): array => [
                    'id' => $payment->id,
                    'reference' => $payment->reference,
                    'order_code' => $payment->order?->code,
                    'customer_name' => $payment->order?->customer_name ?? 'Pelanggan',
                    'method' => $payment->method,
                    'amount' => $payment->amount,
                    'restaurant_income' => (int) ($payment->order?->item_subtotal ?? 0),
                    'provider' => $payment->provider,
                    'status' => $payment->status,
                    'created_at' => $payment->created_at?->toIso8601String(),
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ])->all(),
            ],
        ]);
    }

    public function delivery(Request $request): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        $activeOrder = $restaurant->orders()
            ->whereIn('status', ['ready_for_pickup', 'picked_up'])
            ->with(['restaurant', 'customer', 'items', 'courier', 'events'])
            ->latest('id')->first();
        $recentDeliveries = $restaurant->orders()
            ->whereIn('status', ['delivered', 'cancelled'])
            ->with(['customer', 'courier'])
            ->latest('id')->limit(5)->get();

        return response()->json([
            'data' => [
                'active_order' => $activeOrder === null
                    ? null
                    : (new OrderResource($activeOrder))->resolve($request),
                'recent_deliveries' => $recentDeliveries
                    ->map(fn (FoodOrder $order): array => (new OrderResource($order))->resolve($request))
                    ->all(),
            ],
        ]);
    }

    public function menuItems(Request $request): JsonResponse
    {
        $items = $this->ownedRestaurant($request)->menuItems()->orderBy('category')->orderBy('name')->get();

        return MenuItemResource::collection($items)->response();
    }

    public function storeMenuItem(StoreMenuItemRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_available'] = $data['is_available'] ?? $data['stock'] > 0;
        $menuItem = $this->ownedRestaurant($request)->menuItems()->create($data);

        return (new MenuItemResource($menuItem))->response()->setStatusCode(201);
    }

    public function updateMenuItem(StoreMenuItemRequest $request, MenuItem $menuItem): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($menuItem->restaurant_id === $restaurant->id, 404);

        $menuItem->update($request->validated());

        return (new MenuItemResource($menuItem->refresh()))->response();
    }

    public function deleteMenuItem(Request $request, MenuItem $menuItem): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($menuItem->restaurant_id === $restaurant->id, 404);
        $menuItem->delete();

        return response()->json(['message' => 'Menu berhasil dihapus.']);
    }

    public function updateOrderStatus(Request $request, FoodOrder $foodOrder): JsonResponse
    {
        $request->validate([
            'status' => ['required', Rule::in(['preparing', 'ready_for_pickup'])],
        ]);

        $restaurant = $this->ownedRestaurant($request);
        abort_unless($foodOrder->restaurant_id === $restaurant->id, 404);

        $nextStatus = $request->string('status')->toString();
        $allowedNextStatuses = [
            'confirmed' => 'preparing',
            'preparing' => 'ready_for_pickup',
        ];

        if (($allowedNextStatuses[$foodOrder->status] ?? null) !== $nextStatus) {
            return response()->json(['message' => 'Perubahan status ini tidak sesuai urutan proses pesanan.'], 409);
        }

        $foodOrder->forceFill([
            'status' => $nextStatus,
            'preparing_at' => $nextStatus === 'preparing' ? now() : $foodOrder->preparing_at,
        ])->save();

        $title = $nextStatus === 'preparing' ? 'Dapur mulai memasak' : 'Pesanan siap dijemput kurir';
        OrderEvent::query()->create([
            'food_order_id' => $foodOrder->id,
            'user_id' => $request->user()->id,
            'status' => $nextStatus,
            'title' => $title,
            'description' => $nextStatus === 'ready_for_pickup'
                ? 'Kurir menerima notifikasi untuk mengambil pesanan.'
                : 'Estimasi tiba dihitung dari antrean dapur dan jarak pengantaran.',
        ]);

        $foodOrder->load(['restaurant', 'items', 'courier', 'events']);

        return (new OrderResource($foodOrder))->response();
    }

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function profileData(Restaurant $restaurant): array
    {
        return [
            'id' => $restaurant->id,
            'name' => $restaurant->name,
            'address' => $restaurant->address,
            'city' => $restaurant->city,
            'phone' => $restaurant->phone,
            'latitude' => $restaurant->latitude === null ? null : (float) $restaurant->latitude,
            'longitude' => $restaurant->longitude === null ? null : (float) $restaurant->longitude,
        ];
    }
}
