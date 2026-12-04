<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Courier;
use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Services\DeliveryArrivalGuard;
use App\Services\GeoDistanceCalculator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CourierController extends Controller
{
    private const ACTIVE_ASSIGNMENT_STATUSES = ['ready_for_pickup', 'picked_up'];

    public function profile(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->profileData($this->courier($request))]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90', 'required_with:longitude'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        $courier = $this->courier($request);
        $courier->forceFill([
            'name' => $data['name'],
            'phone' => $data['phone'],
            'home_address' => $data['address'],
            'home_latitude' => $data['latitude'] ?? null,
            'home_longitude' => $data['longitude'] ?? null,
        ])->save();
        $request->user()->forceFill([
            'name' => $data['name'],
            'phone' => $data['phone'],
        ])->save();

        return response()->json(['data' => $this->profileData($courier->refresh())]);
    }

    public function orders(Request $request): JsonResponse
    {
        $courier = $this->courier($request);

        $activeAssignments = FoodOrder::query()
            ->where('courier_id', $courier->id)
            ->whereIn('status', self::ACTIVE_ASSIGNMENT_STATUSES)
            ->get(['user_id', 'restaurant_id', 'delivery_address']);
        $activeRoute = $activeAssignments->first();
        $activeRouteIsConsistent = $activeRoute !== null
            && $activeAssignments->every(fn (FoodOrder $order): bool => $order->user_id === $activeRoute->user_id
                && $order->restaurant_id === $activeRoute->restaurant_id
                && $order->delivery_address === $activeRoute->delivery_address
            );

        $orders = FoodOrder::query()
            ->where(function ($query) use ($courier, $activeAssignments, $activeRoute, $activeRouteIsConsistent): void {
                $query->where(function ($assigned) use ($courier): void {
                    $assigned->where('courier_id', $courier->id)
                        ->whereIn('status', self::ACTIVE_ASSIGNMENT_STATUSES);
                });

                if ($activeAssignments->isEmpty()) {
                    $query->orWhere(function ($available): void {
                        $available->whereNull('courier_id')
                            ->where('status', 'ready_for_pickup');
                    });
                } elseif ($activeRouteIsConsistent) {
                    $query->orWhere(function ($available) use ($activeRoute): void {
                        $available->whereNull('courier_id')
                            ->where('status', 'ready_for_pickup')
                            ->where('user_id', $activeRoute->user_id)
                            ->where('restaurant_id', $activeRoute->restaurant_id)
                            ->where('delivery_address', $activeRoute->delivery_address);
                    });
                }
            })
            ->with(['restaurant', 'items', 'courier', 'events'])
            ->latest('id')
            ->paginate(20);

        return OrderResource::collection($orders)->response();
    }

    public function claim(Request $request, FoodOrder $foodOrder): JsonResponse
    {
        $courier = $this->courier($request);

        DB::transaction(function () use ($courier, $foodOrder, $request): void {
            $lockedCourier = Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = FoodOrder::query()->whereKey($foodOrder->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->status !== 'ready_for_pickup' || $lockedOrder->courier_id !== null) {
                abort(409, 'Pesanan sudah diambil kurir lain atau tidak lagi tersedia.');
            }

            $activeAssignments = FoodOrder::query()
                ->where('courier_id', $lockedCourier->id)
                ->whereIn('status', self::ACTIVE_ASSIGNMENT_STATUSES)
                ->get(['user_id', 'restaurant_id', 'delivery_address']);

            if ($activeAssignments->isEmpty()) {
                if (! $lockedCourier->is_available) {
                    abort(409, 'Kurir sedang tidak tersedia untuk mengambil pesanan baru.');
                }
            } else {
                $sameRoute = $activeAssignments->every(fn (FoodOrder $activeOrder): bool => $activeOrder->user_id === $lockedOrder->user_id
                    && $activeOrder->restaurant_id === $lockedOrder->restaurant_id
                    && $activeOrder->delivery_address === $lockedOrder->delivery_address
                );

                if (! $sameRoute) {
                    abort(409, 'Selesaikan pesanan aktif terlebih dahulu. Kurir hanya dapat menerima pesanan tambahan dari pelanggan, alamat, dan restoran yang sama.');
                }
            }

            $lockedOrder->forceFill(['courier_id' => $courier->id])->save();
            $lockedCourier->forceFill(['is_available' => false])->save();
            OrderEvent::query()->create([
                'food_order_id' => $lockedOrder->id,
                'user_id' => $request->user()->id,
                'status' => $lockedOrder->status,
                'title' => 'Kurir menerima pesanan',
                'description' => $courier->name.' menuju restoran untuk menjemput makanan.',
            ]);
        });

        $foodOrder->refresh()->load(['restaurant', 'items', 'courier', 'events']);

        return (new OrderResource($foodOrder))->response();
    }

    public function updateStatus(
        Request $request,
        FoodOrder $foodOrder,
        DeliveryArrivalGuard $arrivalGuard,
        GeoDistanceCalculator $distanceCalculator,
    ): JsonResponse {
        $data = $request->validate([
            'status' => ['required', Rule::in(['picked_up', 'delivered'])],
            'restaurant_paid' => ['sometimes', 'boolean'],
            'cash_collected' => ['sometimes', 'boolean'],
        ]);
        $courier = $this->courier($request);
        $nextStatus = $data['status'];

        $failure = DB::transaction(function () use (
            $courier,
            $foodOrder,
            $nextStatus,
            $request,
            $data,
            $arrivalGuard,
            $distanceCalculator,
        ): ?JsonResponse {
            $lockedOrder = FoodOrder::query()->whereKey($foodOrder->id)->lockForUpdate()->firstOrFail();
            $lockedCourier = Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();

            if ($lockedOrder->courier_id !== $lockedCourier->id) {
                abort(404);
            }

            $allowedNextStatuses = [
                'ready_for_pickup' => 'picked_up',
                'picked_up' => 'delivered',
            ];
            if (($allowedNextStatuses[$lockedOrder->status] ?? null) !== $nextStatus) {
                return response()->json(['message' => 'Perubahan status ini tidak sesuai urutan pengantaran.'], 409);
            }

            $isCashOrder = $lockedOrder->payment_method === 'cash';
            if ($nextStatus === 'picked_up' && $isCashOrder && ! ($data['restaurant_paid'] ?? false)) {
                return response()->json([
                    'message' => 'Bayar subtotal menu ke restoran terlebih dahulu, lalu konfirmasi pembayaran sebelum menjemput pesanan COD.',
                ], 422);
            }

            if ($nextStatus === 'delivered') {
                if ($isCashOrder && ! ($data['cash_collected'] ?? false)) {
                    return response()->json([
                        'message' => 'Pesanan COD hanya dapat diselesaikan setelah uang tunai dari pelanggan diterima.',
                    ], 422);
                }

                $arrivalIssue = $arrivalGuard->rejectionReason($lockedOrder, $lockedCourier, $distanceCalculator);
                if ($arrivalIssue !== null) {
                    return response()->json(['message' => $arrivalIssue], 409);
                }
            }

            $lockedOrder->forceFill([
                'status' => $nextStatus,
                'picked_up_at' => $nextStatus === 'picked_up' ? now() : $lockedOrder->picked_up_at,
                'delivered_at' => $nextStatus === 'delivered' ? now() : $lockedOrder->delivered_at,
                'cod_restaurant_paid_at' => $nextStatus === 'picked_up' && $isCashOrder
                    ? now()
                    : $lockedOrder->cod_restaurant_paid_at,
                'cod_customer_paid_at' => $nextStatus === 'delivered' && $isCashOrder
                    ? now()
                    : $lockedOrder->cod_customer_paid_at,
            ])->save();

            if ($nextStatus === 'delivered' && $isCashOrder && $data['cash_collected']) {
                $lockedOrder->forceFill(['payment_status' => 'paid'])->save();
                $lockedOrder->payment()->lockForUpdate()->firstOrFail()->forceFill([
                    'status' => 'paid',
                    'paid_at' => now(),
                ])->save();
            }

            if ($nextStatus === 'delivered') {
                $hasRemainingActiveOrders = FoodOrder::query()
                    ->where('courier_id', $lockedCourier->id)
                    ->whereIn('status', self::ACTIVE_ASSIGNMENT_STATUSES)
                    ->exists();

                $lockedCourier->forceFill([
                    'is_available' => ! $hasRemainingActiveOrders,
                    'completed_deliveries' => $lockedCourier->completed_deliveries + 1,
                ])->save();
            }

            OrderEvent::query()->create([
                'food_order_id' => $lockedOrder->id,
                'user_id' => $request->user()->id,
                'status' => $nextStatus,
                'title' => $nextStatus === 'picked_up' ? 'Makanan dijemput kurir' : 'Pesanan tiba di tujuan',
                'description' => match (true) {
                    $nextStatus === 'picked_up' && $isCashOrder => 'Kurir mengonfirmasi pembayaran subtotal menu Rp'.$lockedOrder->item_subtotal.' kepada restoran sebelum membawa pesanan.',
                    $nextStatus === 'picked_up' => 'Pesanan sedang diantar langsung ke alamat pelanggan.',
                    $isCashOrder => 'Pelanggan membayar Rp'.$lockedOrder->grand_total.' secara tunai kepada kurir setelah kurir membayar subtotal menu ke restoran.',
                    default => 'Pelanggan menerima pesanan.',
                },
            ]);

            return null;
        });

        if ($failure instanceof JsonResponse) {
            return $failure;
        }

        $foodOrder->refresh()->load(['restaurant', 'items', 'courier', 'events']);

        return (new OrderResource($foodOrder))->response();
    }

    public function updateLocation(Request $request): JsonResponse
    {
        $coordinates = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $courier = $this->courier($request);
        $courier->forceFill([
            ...$coordinates,
            'location_updated_at' => now(),
        ])->save();

        return response()->json(['message' => 'Lokasi kurir diperbarui.']);
    }

    private function courier(Request $request): Courier
    {
        return Courier::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function profileData(Courier $courier): array
    {
        return [
            'name' => $courier->name,
            'phone' => $courier->phone,
            'address' => $courier->home_address,
            'latitude' => $courier->home_latitude === null ? null : (float) $courier->home_latitude,
            'longitude' => $courier->home_longitude === null ? null : (float) $courier->home_longitude,
        ];
    }
}
