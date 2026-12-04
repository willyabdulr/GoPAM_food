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
use App\Models\RestaurantExpense;
use App\Models\RestaurantPromotion;
use App\Services\RestaurantWalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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
                'daily_financials' => $walletService->dailyProfitLoss($restaurant),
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
                    'restaurant_income' => max(0, (int) ($payment->order?->item_subtotal ?? 0) - (int) ($payment->order?->discount_amount ?? 0)),
                    'discount_amount' => (int) ($payment->order?->discount_amount ?? 0),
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

    public function promotions(Request $request): JsonResponse
    {
        $promotions = $this->ownedRestaurant($request)->promotions()
            ->withCount(['orders as redeemed_count' => fn ($orders) => $orders->whereNotIn('status', ['awaiting_payment', 'cancelled'])])
            ->latest('id')
            ->get()
            ->map(fn (RestaurantPromotion $promotion): array => $this->promotionData($promotion))
            ->all();

        return response()->json(['data' => $promotions]);
    }

    public function storePromotion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:100'],
            'code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9_-]{2,39}$/', 'unique:restaurant_promotions,code'],
            'discount_type' => ['required', Rule::in(['fixed', 'percentage'])],
            'discount_value' => ['required', 'integer', 'min:1', 'max:100000000'],
            'minimum_subtotal' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'maximum_discount' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'usage_limit' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ]);

        if ($data['discount_type'] === 'percentage' && $data['discount_value'] > 100) {
            throw ValidationException::withMessages([
                'discount_value' => ['Diskon persentase maksimal 100%.'],
            ]);
        }

        $data['code'] = filled($data['code'] ?? null) ? strtoupper($data['code']) : null;
        $data['minimum_subtotal'] = (int) ($data['minimum_subtotal'] ?? 0);
        $data['starts_at'] = $data['starts_at'] ?? now();
        $data['is_active'] = true;
        $promotion = $this->ownedRestaurant($request)->promotions()->create($data);

        return response()->json(['data' => $this->promotionData($promotion)], 201);
    }

    public function updatePromotion(Request $request, RestaurantPromotion $promotion): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($promotion->restaurant_id === $restaurant->id, 404);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $promotion->forceFill($data)->save();

        return response()->json(['data' => $this->promotionData($promotion->refresh())]);
    }

    public function storeExpense(Request $request): JsonResponse
    {
        $data = $request->validate([
            'business_date' => ['required', 'date', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:120'],
            'amount' => ['required', 'integer', 'min:1', 'max:100000000'],
        ]);
        $data['created_by'] = $request->user()->id;
        $expense = $this->ownedRestaurant($request)->expenses()->create($data);

        return response()->json(['data' => [
            'id' => $expense->id,
            'business_date' => $expense->business_date->toDateString(),
            'description' => $expense->description,
            'amount' => (int) $expense->amount,
        ]], 201);
    }

    public function deleteExpense(Request $request, RestaurantExpense $expense): JsonResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($expense->restaurant_id === $restaurant->id, 404);
        $expense->delete();

        return response()->json(['message' => 'Biaya harian dihapus.']);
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
    private function promotionData(RestaurantPromotion $promotion): array
    {
        return [
            'id' => $promotion->id,
            'title' => $promotion->title,
            'code' => $promotion->code,
            'discount_type' => $promotion->discount_type,
            'discount_value' => (int) $promotion->discount_value,
            'minimum_subtotal' => (int) $promotion->minimum_subtotal,
            'maximum_discount' => $promotion->maximum_discount === null ? null : (int) $promotion->maximum_discount,
            'starts_at' => $promotion->starts_at->toIso8601String(),
            'ends_at' => $promotion->ends_at->toIso8601String(),
            'usage_limit' => $promotion->usage_limit,
            'redeemed_count' => (int) ($promotion->redeemed_count ?? 0),
            'is_active' => $promotion->is_active,
        ];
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
