<?php

namespace App\Services;

use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class PaymentReconciliationService
{
    public function __construct(
        private readonly XenditPaymentSessionGateway $gateway,
        private readonly AdminActivityLogger $activityLogger,
    ) {}

    public function reconcile(Payment $payment, User $actor): string
    {
        if ($payment->provider !== 'xendit' || $payment->status === 'refunded') {
            throw ValidationException::withMessages([
                'payment' => ['Transaksi ini bukan sesi Xendit yang dapat disinkronkan.'],
            ]);
        }

        $sessionId = $payment->metadata['session_id'] ?? null;
        if (! is_string($sessionId) || $sessionId === '') {
            throw ValidationException::withMessages([
                'payment' => ['Referensi sesi Xendit tidak tersedia pada transaksi ini.'],
            ]);
        }

        try {
            $providerData = $this->gateway->retrieve($sessionId);
        } catch (Throwable $exception) {
            $this->activityLogger->record(
                $actor,
                'payment.reconciliation_failed',
                'Pemeriksaan status Xendit gagal untuk '.$payment->reference.'.',
                Payment::class,
                $payment->id,
                ['exception_type' => $exception::class],
            );

            throw $exception;
        }
        $payment->loadMissing('order');
        $order = $payment->order;
        if ($order === null
            || ($providerData['reference_id'] ?? null) !== $order->code
            || ! is_numeric($providerData['amount'] ?? null)
            || (int) $providerData['amount'] !== (int) $order->grand_total
            || ($providerData['currency'] ?? null) !== 'IDR') {
            $this->activityLogger->record(
                $actor,
                'payment.reconciliation_mismatch',
                'Sinkronisasi pembayaran ditolak karena data Xendit tidak cocok untuk '.$payment->reference.'.',
                Payment::class,
                $payment->id,
                ['provider_status' => $providerData['status'] ?? null],
            );

            throw ValidationException::withMessages([
                'payment' => ['Referensi, jumlah, atau mata uang dari Xendit tidak cocok. Status transaksi tidak diubah.'],
            ]);
        }

        $providerStatus = strtoupper((string) ($providerData['status'] ?? ''));
        $result = DB::transaction(function () use ($payment, $order, $providerStatus, $actor): array {
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $lockedOrder = FoodOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $oldStatus = $lockedPayment->status;
            if ($oldStatus === 'refunded') {
                return ['old' => $oldStatus, 'new' => $oldStatus, 'changed' => false];
            }

            $nextStatus = match ($providerStatus) {
                'COMPLETED' => 'paid',
                'EXPIRED' => 'expired',
                'CANCELED', 'CANCELLED' => 'cancelled',
                'FAILED' => 'failed',
                'ACTIVE', 'PENDING' => 'pending',
                default => $oldStatus,
            };

            if ($oldStatus === 'paid' && $nextStatus !== 'refunded') {
                $nextStatus = 'paid';
            }
            $changed = $oldStatus !== $nextStatus;
            $metadata = array_merge($lockedPayment->metadata ?? [], [
                'session_status' => $providerStatus,
                'last_reconciled_at' => now()->toIso8601String(),
            ]);
            $lockedPayment->forceFill([
                'provider' => 'xendit',
                'status' => $nextStatus,
                'paid_at' => $nextStatus === 'paid' ? ($lockedPayment->paid_at ?? now()) : $lockedPayment->paid_at,
                'metadata' => $metadata,
            ])->save();

            if ($nextStatus === 'paid') {
                if ($lockedOrder->status === 'awaiting_payment') {
                    $lockedOrder->forceFill([
                        'status' => 'confirmed',
                        'payment_status' => 'paid',
                        'confirmed_at' => $lockedOrder->confirmed_at ?? now(),
                    ])->save();
                    OrderEvent::query()->create([
                        'food_order_id' => $lockedOrder->id,
                        'user_id' => $actor->id,
                        'status' => 'confirmed',
                        'title' => 'Pembayaran diterima setelah sinkronisasi admin',
                        'description' => 'Status diverifikasi langsung dari Xendit.',
                    ]);
                } elseif ($lockedOrder->status === 'cancelled') {
                    $lockedOrder->forceFill(['payment_status' => 'paid'])->save();
                    OrderEvent::query()->create([
                        'food_order_id' => $lockedOrder->id,
                        'user_id' => $actor->id,
                        'status' => 'cancelled',
                        'title' => 'Pembayaran diterima setelah pembatalan',
                        'description' => 'Perlu ditinjau untuk tindak lanjut refund.',
                    ]);
                } else {
                    $lockedOrder->forceFill(['payment_status' => 'paid'])->save();
                }
            } elseif ($lockedOrder->status === 'awaiting_payment'
                && in_array($nextStatus, ['expired', 'cancelled', 'failed'], true)) {
                $lockedOrder->forceFill(['payment_status' => $nextStatus])->save();
            }

            $this->activityLogger->record(
                $actor,
                'payment.reconciled',
                'Menyinkronkan pembayaran '.$lockedPayment->reference.' dari Xendit.',
                Payment::class,
                $lockedPayment->id,
                [
                    'previous_status' => $oldStatus,
                    'provider_status' => $providerStatus,
                    'new_status' => $nextStatus,
                    'changed' => $changed,
                ],
            );

            return ['old' => $oldStatus, 'new' => $nextStatus, 'changed' => $changed];
        });

        return $result['changed']
            ? 'Status Xendit '.$providerStatus.' diterapkan: '.$result['old'].' → '.$result['new'].'.'
            : 'Status sudah sesuai dengan Xendit ('.$providerStatus.'); perubahan dicatat.';
    }
}
