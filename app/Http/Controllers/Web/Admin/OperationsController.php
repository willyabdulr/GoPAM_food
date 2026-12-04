<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Courier;
use App\Models\CourierPayout;
use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\RestaurantPayout;
use App\Models\User;
use App\Services\AdminActivityLogger;
use App\Services\PaymentReconciliationService;
use App\Services\XenditPaymentSessionGateway;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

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

    public function order(FoodOrder $foodOrder): View
    {
        $foodOrder->load(['customer', 'restaurant.owner', 'courier.user', 'payment', 'items', 'events.actor']);

        return view('admin.orders.show', [
            'order' => $foodOrder,
            'couriers' => Courier::query()
                ->whereHas('user', fn ($query) => $query->where('is_active', true)->where('role', 'courier'))
                ->with('user:id,name,phone,is_active')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function cancelOrder(
        Request $request,
        FoodOrder $foodOrder,
        AdminActivityLogger $activityLogger,
        XenditPaymentSessionGateway $paymentGateway,
    ): RedirectResponse {
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:8', 'max:500'],
            'refund_reference' => ['nullable', 'string', 'max:120'],
            'refund_confirmed' => ['nullable', 'boolean'],
        ]);
        $foodOrder->load('payment');

        if (! in_array($foodOrder->status, ['awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup'], true)) {
            return back()->with('error', 'Pesanan yang sudah dijemput atau selesai tidak dapat dibatalkan dari panel admin.');
        }

        if ($foodOrder->payment?->status === 'paid'
            && (blank($data['refund_reference'] ?? null) || ! ($data['refund_confirmed'] ?? false))) {
            throw ValidationException::withMessages([
                'refund_reference' => ['Lakukan refund penuh melalui Xendit terlebih dahulu, lalu masukkan referensinya dan konfirmasi.'],
            ]);
        }

        $providerStatus = null;
        $sessionId = $foodOrder->payment?->metadata['session_id'] ?? null;
        if ($foodOrder->payment?->provider === 'xendit'
            && $foodOrder->payment->status === 'pending'
            && is_string($sessionId)
            && $sessionId !== '') {
            try {
                $session = $paymentGateway->retrieve($sessionId);
                $providerStatus = strtoupper((string) ($session['status'] ?? ''));
                if ($providerStatus === 'COMPLETED') {
                    return back()->with('error', 'Xendit sudah menyelesaikan pembayaran ini. Sinkronkan status pembayaran sebelum menindaklanjuti pesanan.');
                }
                if ($providerStatus === 'ACTIVE') {
                    $paymentGateway->cancel($sessionId);
                    $providerStatus = 'CANCELED';
                } elseif (! in_array($providerStatus, ['EXPIRED', 'CANCELED', 'CANCELLED'], true)) {
                    return back()->with('error', 'Status sesi Xendit tidak dikenal. Pesanan tidak diubah; periksa transaksi di Xendit.');
                }
            } catch (\Throwable $exception) {
                report($exception);

                return back()->with('error', 'Sesi pembayaran belum dapat dibatalkan di Xendit. Pesanan tidak diubah.');
            }
        }

        $result = DB::transaction(function () use ($request, $foodOrder, $data, $activityLogger, $providerStatus): array {
            $order = FoodOrder::query()->whereKey($foodOrder->id)->lockForUpdate()->firstOrFail();
            if (! in_array($order->status, ['awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup'], true)) {
                return ['success' => false, 'message' => 'Status pesanan berubah saat diproses; muat ulang halaman.'];
            }

            $payment = $order->payment()->lockForUpdate()->first();
            if ($payment?->status === 'paid'
                && (blank($data['refund_reference'] ?? null) || ! ($data['refund_confirmed'] ?? false))) {
                return ['success' => false, 'message' => 'Pembayaran menjadi lunas. Verifikasi refund sebelum membatalkan pesanan.'];
            }

            $courierId = $order->courier_id;
            $isRefunded = in_array($payment?->status, ['paid', 'refunded'], true);
            $order->forceFill([
                'status' => 'cancelled',
                'cancelled_at' => now(),
                'courier_id' => null,
                'payment_status' => $isRefunded ? 'refunded' : 'cancelled',
            ])->save();

            if ($payment !== null) {
                if ($payment->status === 'paid') {
                    $payment->forceFill([
                        'status' => 'refunded',
                        'refunded_at' => now(),
                        'refund_reference' => trim((string) $data['refund_reference']),
                    ])->save();
                } elseif ($payment->status !== 'refunded') {
                    $payment->forceFill([
                        'status' => 'cancelled',
                        'metadata' => array_merge($payment->metadata ?? [], array_filter([
                            'session_status' => $providerStatus,
                        ])),
                    ])->save();
                }
            }

            if ($courierId !== null) {
                $courier = Courier::query()->whereKey($courierId)->lockForUpdate()->first();
                if ($courier !== null) {
                    $courier->loadMissing('user');
                    $hasOtherActiveOrders = FoodOrder::query()
                        ->where('courier_id', $courier->id)
                        ->whereIn('status', ['ready_for_pickup', 'picked_up'])
                        ->exists();
                    if (! $hasOtherActiveOrders && $courier->user?->is_active) {
                        $courier->forceFill(['is_available' => true])->save();
                    }
                }
            }

            $reason = trim($data['reason']);
            $refundReference = $payment?->refund_reference ?? ($data['refund_reference'] ?? null);
            $eventDescription = 'Alasan admin: '.$reason;
            if ($isRefunded) {
                $eventDescription .= ' Refund penuh diverifikasi; referensi '.$refundReference.'.';
            }
            OrderEvent::query()->create([
                'food_order_id' => $order->id,
                'user_id' => $request->user()->id,
                'status' => 'cancelled',
                'title' => 'Pesanan dibatalkan admin',
                'description' => $eventDescription,
            ]);
            $activityLogger->record(
                $request->user(),
                'order.cancelled',
                'Membatalkan pesanan '.$order->code.'.',
                FoodOrder::class,
                $order->id,
                [
                    'reason' => $reason,
                    'refund_reference' => $isRefunded ? $refundReference : null,
                ],
            );

            return ['success' => true, 'message' => 'Pesanan dibatalkan dan alasan dicatat.'];
        });

        return $result['success']
            ? redirect()->route('admin.orders.show', $foodOrder)->with('success', $result['message'])
            : back()->with('error', $result['message']);
    }

    public function assignCourier(Request $request, FoodOrder $foodOrder, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate([
            'courier_id' => ['required', 'integer', Rule::exists('couriers', 'id')],
            'reason' => ['required', 'string', 'min:8', 'max:500'],
        ]);

        $result = DB::transaction(function () use ($request, $foodOrder, $data, $activityLogger): array {
            $order = FoodOrder::query()->whereKey($foodOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->status !== 'ready_for_pickup') {
                return ['success' => false, 'message' => 'Kurir hanya dapat ditetapkan untuk pesanan yang siap dijemput.'];
            }

            $newCourier = Courier::query()->whereKey($data['courier_id'])->lockForUpdate()->firstOrFail();
            $newCourier->load('user');
            if ($newCourier->user === null || ! $newCourier->user->is_active || $newCourier->user->role !== 'courier') {
                return ['success' => false, 'message' => 'Akun kurir tidak aktif. Pilih kurir aktif lainnya.'];
            }
            if ((int) $order->courier_id === (int) $newCourier->id) {
                return ['success' => false, 'message' => 'Kurir ini sudah ditugaskan pada pesanan.'];
            }

            $activeOrders = FoodOrder::query()
                ->where('courier_id', $newCourier->id)
                ->whereIn('status', ['ready_for_pickup', 'picked_up'])
                ->lockForUpdate()
                ->get(['user_id', 'restaurant_id', 'delivery_address']);
            if ($activeOrders->isEmpty()) {
                if (! $newCourier->is_available) {
                    return ['success' => false, 'message' => 'Kurir sedang tidak tersedia.'];
                }
            } elseif (! $activeOrders->every(fn (FoodOrder $activeOrder): bool => $activeOrder->user_id === $order->user_id
                && $activeOrder->restaurant_id === $order->restaurant_id
                && $activeOrder->delivery_address === $order->delivery_address)) {
                return ['success' => false, 'message' => 'Penugasan tambahan hanya boleh untuk pelanggan, alamat, dan restoran yang sama.'];
            }

            $previousCourierId = $order->courier_id;
            $order->forceFill(['courier_id' => $newCourier->id])->save();
            $newCourier->forceFill(['is_available' => false])->save();

            if ($previousCourierId !== null) {
                $previousCourier = Courier::query()->whereKey($previousCourierId)->lockForUpdate()->first();
                if ($previousCourier !== null) {
                    $previousCourier->loadMissing('user');
                    $hasOtherActiveOrders = FoodOrder::query()
                        ->where('courier_id', $previousCourier->id)
                        ->whereIn('status', ['ready_for_pickup', 'picked_up'])
                        ->exists();
                    if (! $hasOtherActiveOrders && $previousCourier->user?->is_active) {
                        $previousCourier->forceFill(['is_available' => true])->save();
                    }
                }
            }

            $reason = trim($data['reason']);
            OrderEvent::query()->create([
                'food_order_id' => $order->id,
                'user_id' => $request->user()->id,
                'status' => $order->status,
                'title' => 'Admin menetapkan kurir',
                'description' => 'Kurir '.$newCourier->name.' ditetapkan. Alasan: '.$reason,
            ]);
            $activityLogger->record(
                $request->user(),
                'order.courier_assigned',
                'Menetapkan kurir '.$newCourier->name.' untuk pesanan '.$order->code.'.',
                FoodOrder::class,
                $order->id,
                [
                    'from_courier_id' => $previousCourierId,
                    'to_courier_id' => $newCourier->id,
                    'reason' => $reason,
                ],
            );

            return ['success' => true, 'message' => 'Kurir berhasil ditetapkan.'];
        });

        return $result['success']
            ? redirect()->route('admin.orders.show', $foodOrder)->with('success', $result['message'])
            : back()->with('error', $result['message']);
    }

    public function transactions(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', Rule::in(['pending', 'paid', 'expired', 'cancelled', 'failed', 'refunded', 'processing', 'succeeded', 'reversed'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $search = trim((string) ($filters['q'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $from = filled($filters['from'] ?? null) ? now()->parse($filters['from'])->startOfDay() : null;
        $to = filled($filters['to'] ?? null) ? now()->parse($filters['to'])->endOfDay() : null;

        return view('admin.transactions.index', [
            'payments' => Payment::query()
                ->with(['order.restaurant', 'order.customer'])
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($from !== null, fn ($query) => $query->where('created_at', '>=', $from))
                ->when($to !== null, fn ($query) => $query->where('created_at', '<=', $to))
                ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                    $inner->where('reference', 'like', '%'.$search.'%')
                        ->orWhereHas('order', fn ($orderQuery) => $orderQuery
                            ->where('code', 'like', '%'.$search.'%')
                            ->orWhere('customer_name', 'like', '%'.$search.'%')
                            ->orWhereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery
                                ->where('name', 'like', '%'.$search.'%')));
                }))
                ->latest('id')
                ->paginate(10, ['*'], 'payments_page')
                ->withQueryString(),
            'restaurantPayouts' => RestaurantPayout::query()
                ->with('restaurant')
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($from !== null, fn ($query) => $query->where('requested_at', '>=', $from))
                ->when($to !== null, fn ($query) => $query->where('requested_at', '<=', $to))
                ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                    $inner->where('reference_id', 'like', '%'.$search.'%')
                        ->orWhereHas('restaurant', fn ($restaurantQuery) => $restaurantQuery->where('name', 'like', '%'.$search.'%'));
                }))
                ->latest('id')
                ->paginate(10, ['*'], 'restaurant_payouts_page')
                ->withQueryString(),
            'courierPayouts' => CourierPayout::query()
                ->with('courier.user')
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->when($from !== null, fn ($query) => $query->where('requested_at', '>=', $from))
                ->when($to !== null, fn ($query) => $query->where('requested_at', '<=', $to))
                ->when($search !== '', fn ($query) => $query->where(function ($inner) use ($search): void {
                    $inner->where('reference_id', 'like', '%'.$search.'%')
                        ->orWhereHas('courier', fn ($courierQuery) => $courierQuery
                            ->where('name', 'like', '%'.$search.'%')
                            ->orWhereHas('user', fn ($userQuery) => $userQuery->where('email', 'like', '%'.$search.'%')));
                }))
                ->latest('id')
                ->paginate(10, ['*'], 'courier_payouts_page')
                ->withQueryString(),
            'filters' => [
                'q' => $search,
                'status' => $status,
                'from' => $from?->toDateString() ?? '',
                'to' => $to?->toDateString() ?? '',
            ],
        ]);
    }

    public function reconcilePayment(Request $request, Payment $payment, PaymentReconciliationService $reconciliation): RedirectResponse
    {
        try {
            $message = $reconciliation->reconcile($payment, $request->user());
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);

            return back()->with('error', 'Status Xendit belum dapat diperiksa. Transaksi tidak ditandai lunas secara manual.');
        }

        return back()->with('success', $message);
    }

    public function restaurantPayoutFollowUp(Request $request, RestaurantPayout $payout, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:160']]);
        $note = trim($data['note']);
        $activityLogger->record(
            $request->user(),
            'payout.follow_up',
            'Tindak lanjut pencairan resto '.$payout->reference_id.': '.$note,
            RestaurantPayout::class,
            $payout->id,
            ['payout_type' => 'restaurant', 'status' => $payout->status, 'note' => $note],
        );

        return back()->with('success', 'Catatan tindak lanjut pencairan resto tersimpan di aktivitas admin.');
    }

    public function courierPayoutFollowUp(Request $request, CourierPayout $payout, AdminActivityLogger $activityLogger): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'min:8', 'max:160']]);
        $note = trim($data['note']);
        $activityLogger->record(
            $request->user(),
            'payout.follow_up',
            'Tindak lanjut pencairan kurir '.$payout->reference_id.': '.$note,
            CourierPayout::class,
            $payout->id,
            ['payout_type' => 'courier', 'status' => $payout->status, 'note' => $note],
        );

        return back()->with('success', 'Catatan tindak lanjut pencairan kurir tersimpan di aktivitas admin.');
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
