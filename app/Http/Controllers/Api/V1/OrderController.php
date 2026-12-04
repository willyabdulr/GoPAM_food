<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\FoodOrder;
use App\Models\MenuItem;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\RestaurantPromotion;
use App\Models\WebhookEvent;
use App\Services\DeliveryEtaCalculator;
use App\Services\DeliveryFeeCalculator;
use App\Services\GeoDistanceCalculator;
use App\Services\XenditPaymentSessionGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $orders = FoodOrder::query()
            ->where('user_id', $request->user()->id)
            ->with(['restaurant', 'items', 'courier', 'events', 'payment'])
            ->latest('id')
            ->paginate(15);

        return OrderResource::collection($orders)->response();
    }

    public function deliveryQuote(Request $request, DeliveryFeeCalculator $feeCalculator, GeoDistanceCalculator $distanceCalculator): JsonResponse
    {
        $data = $request->validate([
            'restaurant_id' => ['required', 'integer', 'exists:restaurants,id'],
            'delivery_latitude' => ['required', 'numeric', 'between:-90,90'],
            'delivery_longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $restaurant = Restaurant::query()->findOrFail($data['restaurant_id']);

        return response()->json([
            'data' => $feeCalculator->quote(
                $restaurant,
                (float) $data['delivery_latitude'],
                (float) $data['delivery_longitude'],
                $distanceCalculator,
            ),
        ]);
    }

    public function store(
        StoreOrderRequest $request,
        DeliveryFeeCalculator $feeCalculator,
        GeoDistanceCalculator $distanceCalculator,
        DeliveryEtaCalculator $etaCalculator,
    ): JsonResponse {
        $data = $request->validated();

        $order = DB::transaction(function () use ($data, $request, $feeCalculator, $distanceCalculator, $etaCalculator): FoodOrder {
            $restaurant = Restaurant::query()->whereKey($data['restaurant_id'])->lockForUpdate()->firstOrFail();

            if (! $restaurant->is_open) {
                throw ValidationException::withMessages(['restaurant_id' => ['Restoran sedang tutup.']]);
            }

            $orderLines = [];
            $itemSubtotal = 0;

            foreach ($data['items'] as $line) {
                $menuItem = MenuItem::query()
                    ->whereKey($line['menu_item_id'])
                    ->where('restaurant_id', $restaurant->id)
                    ->lockForUpdate()
                    ->first();

                if ($menuItem === null || ! $menuItem->is_available) {
                    throw ValidationException::withMessages([
                        'items' => ['Menu berubah atau tidak tersedia. Muat ulang daftar menu sebelum memesan.'],
                    ]);
                }

                if ($menuItem->stock < $line['quantity']) {
                    throw ValidationException::withMessages([
                        'items' => ["Stok {$menuItem->name} tersisa {$menuItem->stock}."],
                    ]);
                }

                $lineTotal = $menuItem->price * $line['quantity'];
                $itemSubtotal += $lineTotal;
                $orderLines[] = [
                    'menu_item' => $menuItem,
                    'quantity' => $line['quantity'],
                    'note' => $line['note'] ?? null,
                    'line_total' => $lineTotal,
                ];
            }

            $promotion = null;
            $discountAmount = 0;
            if (isset($data['promotion_id'])) {
                $promotion = RestaurantPromotion::query()
                    ->whereKey($data['promotion_id'])
                    ->where('restaurant_id', $restaurant->id)
                    ->lockForUpdate()
                    ->first();

                if ($promotion === null || ! $promotion->is_active
                    || $promotion->starts_at->isFuture() || $promotion->ends_at->isPast()) {
                    throw ValidationException::withMessages([
                        'promotion_id' => ['Promo tidak tersedia atau sudah berakhir. Muat ulang daftar promo.'],
                    ]);
                }

                if ($itemSubtotal < $promotion->minimum_subtotal) {
                    throw ValidationException::withMessages([
                        'promotion_id' => ['Subtotal belum memenuhi minimum penggunaan promo.'],
                    ]);
                }

                $redeemedCount = $promotion->orders()
                    ->whereNotIn('status', ['awaiting_payment', 'cancelled'])
                    ->count();
                if ($promotion->usage_limit !== null && $redeemedCount >= $promotion->usage_limit) {
                    throw ValidationException::withMessages([
                        'promotion_id' => ['Kuota promo sudah habis.'],
                    ]);
                }

                $discountAmount = $promotion->discount_type === 'percentage'
                    ? (int) round($itemSubtotal * $promotion->discount_value / 100)
                    : $promotion->discount_value;
                if ($promotion->maximum_discount !== null) {
                    $discountAmount = min($discountAmount, $promotion->maximum_discount);
                }
                $discountAmount = min($discountAmount, $itemSubtotal);
            }

            $deliveryQuote = $feeCalculator->quote(
                $restaurant,
                (float) $data['delivery_latitude'],
                (float) $data['delivery_longitude'],
                $distanceCalculator,
            );
            $deliveryFee = $deliveryQuote['delivery_fee'];
            $serviceFee = $data['payment_method'] === 'digital' ? 2000 : 0;
            $eta = $etaCalculator->estimate(
                $restaurant,
                isset($data['delivery_latitude']) ? (float) $data['delivery_latitude'] : null,
                isset($data['delivery_longitude']) ? (float) $data['delivery_longitude'] : null,
            );
            $order = FoodOrder::query()->create([
                'user_id' => $request->user()->id,
                'restaurant_id' => $restaurant->id,
                'code' => 'GP-'.now()->format('ymd').'-'.Str::upper(Str::random(5)),
                'customer_name' => $request->user()->name,
                'customer_phone' => $data['customer_phone'],
                'delivery_address' => $data['delivery_address'],
                'delivery_latitude' => $data['delivery_latitude'] ?? null,
                'delivery_longitude' => $data['delivery_longitude'] ?? null,
                'delivery_distance_km' => $deliveryQuote['distance_km'],
                'courier_earning' => $deliveryQuote['courier_earning'],
                'customer_note' => $data['customer_note'] ?? null,
                'promotion_id' => $promotion?->id,
                'promotion_title' => $promotion?->title,
                'promotion_code' => $promotion?->code,
                'item_subtotal' => $itemSubtotal,
                'delivery_fee' => $deliveryFee,
                'service_fee' => $serviceFee,
                'discount_amount' => $discountAmount,
                'grand_total' => $itemSubtotal - $discountAmount + $deliveryFee + $serviceFee,
                'eta_minute' => $eta['eta_minute'],
                'eta_latest' => $eta['eta_latest'],
                'status' => 'awaiting_payment',
                'payment_method' => $data['payment_method'],
                'payment_status' => 'pending',
            ]);

            foreach ($orderLines as $line) {
                $menuItem = $line['menu_item'];
                $menuItem->decrement('stock', $line['quantity']);

                OrderItem::query()->create([
                    'food_order_id' => $order->id,
                    'menu_item_id' => $menuItem->id,
                    'item_name' => $menuItem->name,
                    'unit_price' => $menuItem->price,
                    'quantity' => $line['quantity'],
                    'line_total' => $line['line_total'],
                    'note' => $line['note'],
                ]);
            }

            Payment::query()->create([
                'food_order_id' => $order->id,
                'reference' => 'PAY-'.Str::upper(Str::random(10)),
                'method' => $data['payment_method'],
                'amount' => $order->grand_total,
                'status' => 'pending',
                'provider' => $data['payment_method'] === 'digital' ? 'xendit' : 'manual',
                'metadata' => ['mode' => $data['payment_method'] === 'digital' ? 'hosted_checkout' : 'cash_on_delivery'],
            ]);

            $this->recordEvent($order, 'awaiting_payment', 'Pesanan dibuat', 'Rincian dan total biaya sudah dikunci.', $request->user()->id);

            return $order;
        });

        $order->load(['restaurant', 'items', 'courier', 'events', 'payment']);

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Request $request, int $order): JsonResponse
    {
        $foodOrder = $this->customerOrder($request, $order);
        $foodOrder->load(['restaurant', 'items', 'courier', 'events', 'payment']);

        return (new OrderResource($foodOrder))->response();
    }

    public function pay(Request $request, int $order, XenditPaymentSessionGateway $gateway): JsonResponse
    {
        $foodOrder = $this->customerOrder($request, $order)->load('payment');

        if ($foodOrder->status !== 'awaiting_payment') {
            return response()->json(['message' => 'Pesanan ini sudah diproses.'], 409);
        }

        if ($foodOrder->payment_method === 'digital') {
            $payment = $foodOrder->payment;
            if ($payment === null || $payment->status === 'cancelled') {
                return response()->json(['message' => 'Data pembayaran pesanan tidak tersedia.'], 409);
            }

            if ($payment->status === 'paid') {
                return response()->json(['message' => 'Pembayaran sudah diterima.'], 409);
            }

            $metadata = $payment->metadata ?? [];
            if ($payment->status === 'pending' && ! empty($metadata['payment_url'])) {
                $expiresAt = $metadata['expires_at'] ?? null;
                $expiryTimestamp = is_string($expiresAt) ? strtotime($expiresAt) : false;
                if ($expiryTimestamp === false || $expiryTimestamp > now()->timestamp) {
                    return (new OrderResource($foodOrder->load(['restaurant', 'items', 'courier', 'events'])))->response();
                }

                $payment->forceFill(['status' => 'expired'])->save();
                $foodOrder->forceFill(['payment_status' => 'expired'])->save();
            }

            try {
                $session = $gateway->create($foodOrder);
            } catch (\Throwable $exception) {
                report($exception);

                return response()->json(['message' => 'Gateway pembayaran belum dapat membuat sesi. Coba lagi sebentar.'], 502);
            }
            $sessionId = $session['session_id'] ?? $session['payment_session_id'] ?? $session['id'] ?? null;
            $paymentUrl = $session['payment_link_url'] ?? $session['url'] ?? null;
            $expiresAt = $session['expires_at'] ?? null;

            if (! is_string($sessionId) || $sessionId === '' || ! is_string($paymentUrl) || ! filter_var($paymentUrl, FILTER_VALIDATE_URL) || strtolower((string) parse_url($paymentUrl, PHP_URL_SCHEME)) !== 'https') {
                return response()->json(['message' => 'Gateway tidak mengembalikan tautan pembayaran yang valid.'], 502);
            }

            $host = strtolower((string) parse_url($paymentUrl, PHP_URL_HOST));
            if (! in_array($host, ['checkout.xendit.co', 'checkout-staging.xendit.co', 'xen.to', 'dev.xen.to'], true)) {
                return response()->json(['message' => 'Gateway mengembalikan domain checkout yang tidak dikenal.'], 502);
            }

            $payment->forceFill([
                'provider' => 'xendit',
                'status' => 'pending',
                'metadata' => [
                    'mode' => 'hosted_checkout',
                    'session_id' => $sessionId,
                    'payment_url' => $paymentUrl,
                    'expires_at' => $expiresAt,
                    'session_status' => $session['status'] ?? 'ACTIVE',
                ],
            ])->save();

            $foodOrder->forceFill(['payment_status' => 'pending'])->save();
            $foodOrder->refresh()->load(['restaurant', 'items', 'courier', 'events', 'payment']);

            return (new OrderResource($foodOrder))->response();
        }

        if ($foodOrder->payment_method !== 'cash') {
            return response()->json(['message' => 'Metode pembayaran tidak didukung.'], 422);
        }

        DB::transaction(function () use ($foodOrder, $request): void {
            $payment = $foodOrder->payment()->lockForUpdate()->firstOrFail();

            $payment->forceFill([
                'status' => 'pending',
                'paid_at' => null,
            ])->save();

            $foodOrder->forceFill([
                'status' => 'confirmed',
                'payment_status' => 'cash_on_delivery',
                'confirmed_at' => now(),
            ])->save();

            $this->recordEvent(
                $foodOrder,
                'confirmed',
                'Pesanan dikonfirmasi',
                'Pembayaran tunai dilakukan saat pesanan diterima.',
                $request->user()->id,
            );
        });

        $foodOrder->refresh()->load(['restaurant', 'items', 'courier', 'events', 'payment']);

        return (new OrderResource($foodOrder))->response();
    }

    public function paymentWebhook(Request $request): JsonResponse
    {
        $callbackToken = (string) config('services.xendit.payment_callback_token');
        if ($callbackToken === '') {
            return response()->json(['message' => 'Webhook pembayaran belum dikonfigurasi.'], 503);
        }

        $providedToken = (string) $request->header('x-callback-token', '');
        if ($providedToken === '' || ! hash_equals($callbackToken, $providedToken)) {
            return response()->json(['message' => 'Callback token tidak valid.'], 403);
        }

        $payload = $request->all();
        $event = (string) ($payload['event'] ?? '');
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;
        $sessionId = $data['session_id'] ?? $data['payment_session_id'] ?? $data['id'] ?? null;
        $referenceId = $data['reference_id'] ?? null;
        try {
            WebhookEvent::query()->create([
                'source' => 'payment',
                'event' => mb_substr($event, 0, 120),
                'reference' => is_scalar($referenceId) ? mb_substr((string) $referenceId, 0, 120) : null,
                'verified' => true,
                'status_code' => 200,
                'payload_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''),
                'received_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        if (! is_string($sessionId) || $sessionId === '' || ! in_array($event, ['payment_session.completed', 'payment_session.expired'], true)) {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        $payment = Payment::query()->where('metadata->session_id', $sessionId)->first();
        if ($payment === null) {
            return response()->json(['received' => true, 'ignored' => true]);
        }

        DB::transaction(function () use ($payment, $sessionId, $referenceId, $event, $data): void {
            $foodOrder = FoodOrder::query()->whereKey($payment->food_order_id)->lockForUpdate()->first();
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            if ($foodOrder === null || $lockedPayment === null) {
                return;
            }

            $metadata = $lockedPayment->metadata ?? [];
            if (($metadata['session_id'] ?? null) !== $sessionId || $referenceId !== $foodOrder->code) {
                return;
            }

            if ($event === 'payment_session.completed') {
                $amount = $data['amount'] ?? null;
                $currency = $data['currency'] ?? null;
                if (($data['status'] ?? null) !== 'COMPLETED' || ! is_numeric($amount) || (int) $amount !== (int) $foodOrder->grand_total || $currency !== 'IDR') {
                    return;
                }

                if (in_array($lockedPayment->status, ['paid', 'refunded'], true)) {
                    return;
                }

                $lockedPayment->forceFill([
                    'provider' => 'xendit',
                    'status' => 'paid',
                    'paid_at' => now(),
                    'metadata' => array_merge($metadata, [
                        'session_status' => 'COMPLETED',
                        'payment_id' => $data['payment_id'] ?? null,
                        'payment_method' => $data['payment_method'] ?? $data['channel_code'] ?? null,
                    ]),
                ])->save();

                if ($foodOrder->status === 'awaiting_payment') {
                    $foodOrder->forceFill([
                        'status' => 'confirmed',
                        'payment_status' => 'paid',
                        'confirmed_at' => now(),
                    ])->save();
                    $this->recordEvent($foodOrder, 'confirmed', 'Pembayaran diterima', 'Pembayaran digital telah dikonfirmasi oleh Xendit.', $foodOrder->user_id);
                } elseif ($foodOrder->status === 'cancelled') {
                    $foodOrder->forceFill(['payment_status' => 'paid'])->save();
                    $this->recordEvent($foodOrder, 'cancelled', 'Pembayaran diterima setelah pembatalan', 'Perlu ditinjau oleh admin untuk tindak lanjut pengembalian dana.', $foodOrder->user_id);
                } else {
                    $foodOrder->forceFill(['payment_status' => 'paid'])->save();
                }

                return;
            }

            if ($lockedPayment->status === 'pending') {
                $lockedPayment->forceFill([
                    'status' => 'expired',
                    'metadata' => array_merge($metadata, ['session_status' => 'EXPIRED']),
                ])->save();
                if ($foodOrder->status === 'awaiting_payment') {
                    $foodOrder->forceFill(['payment_status' => 'expired'])->save();
                }
            }
        });

        return response()->json(['received' => true]);
    }

    public function cancel(Request $request, int $order, XenditPaymentSessionGateway $gateway): JsonResponse
    {
        $foodOrder = $this->customerOrder($request, $order);

        if (! in_array($foodOrder->status, ['awaiting_payment', 'confirmed'], true)) {
            return response()->json(['message' => 'Pesanan tidak dapat dibatalkan setelah mulai disiapkan.'], 409);
        }

        $payment = $foodOrder->payment;
        if ($payment?->status === 'paid') {
            return response()->json(['message' => 'Pesanan sudah dibayar. Hubungi dukungan untuk meminta pengembalian dana.'], 409);
        }

        $sessionId = $payment?->metadata['session_id'] ?? null;
        if ($foodOrder->payment_method === 'digital' && is_string($sessionId) && $sessionId !== '' && $payment->status === 'pending') {
            try {
                $session = $gateway->retrieve($sessionId);
                $sessionStatus = strtoupper((string) ($session['status'] ?? ''));

                if ($sessionStatus === 'COMPLETED') {
                    return response()->json(['message' => 'Pembayaran sudah diterima dan pesanan tidak dapat dibatalkan.'], 409);
                }

                if ($sessionStatus === 'ACTIVE') {
                    $gateway->cancel($sessionId);
                } elseif ($sessionStatus !== 'EXPIRED' && $sessionStatus !== 'CANCELED' && $sessionStatus !== 'CANCELLED') {
                    return response()->json(['message' => 'Status pembayaran belum dapat dipastikan. Coba lagi sebentar.'], 409);
                }
            } catch (\Throwable) {
                return response()->json(['message' => 'Gateway pembayaran belum dapat dihubungi. Pesanan belum dibatalkan.'], 502);
            }
        }

        DB::transaction(function () use ($foodOrder, $request): void {
            $foodOrder->load('items.menuItem');

            foreach ($foodOrder->items as $orderItem) {
                $orderItem->menuItem?->increment('stock', $orderItem->quantity);
            }

            $foodOrder->forceFill(['status' => 'cancelled', 'payment_status' => 'cancelled', 'cancelled_at' => now()])->save();
            $foodOrder->payment()->update(['status' => 'cancelled']);
            $this->recordEvent($foodOrder, 'cancelled', 'Pesanan dibatalkan', 'Stok menu dikembalikan ke restoran.', $request->user()->id);
        });

        $foodOrder->refresh()->load(['restaurant', 'items', 'courier', 'events', 'payment']);

        return (new OrderResource($foodOrder))->response();
    }

    private function customerOrder(Request $request, int $id): FoodOrder
    {
        return FoodOrder::query()
            ->whereKey($id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
    }

    private function recordEvent(FoodOrder $order, string $status, string $title, string $description, int $userId): void
    {
        OrderEvent::query()->create([
            'food_order_id' => $order->id,
            'user_id' => $userId,
            'status' => $status,
            'title' => $title,
            'description' => $description,
        ]);
    }
}
