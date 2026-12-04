<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Courier;
use App\Models\CourierPayout;
use App\Models\CourierPayoutAccount;
use App\Models\WebhookEvent;
use App\Services\CourierPayoutChannels;
use App\Services\RestaurantWalletService;
use App\Services\XenditPayoutGateway;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CourierWalletController extends Controller
{
    public function index(Request $request, CourierPayoutChannels $channels): JsonResponse
    {
        $courier = $this->courier($request);
        $deliveredOrders = $courier->orders()->where('status', 'delivered');
        $earned = (int) (clone $deliveredOrders)->sum('courier_earning');
        $cashEarned = (int) (clone $deliveredOrders)
            ->where('payment_method', 'cash')
            ->sum('courier_earning');
        $transferableEarned = (int) (clone $deliveredOrders)
            ->where('payment_method', '!=', 'cash')
            ->sum('courier_earning');
        $payouts = $courier->payouts();
        $processing = (int) (clone $payouts)->where('status', 'processing')->sum('amount');
        $paid = (int) (clone $payouts)->where('status', 'succeeded')->sum('amount');

        return response()->json([
            'data' => [
                'summary' => [
                    'earned_total' => $earned,
                    'cash_earned_total' => $cashEarned,
                    'transferable_earned_total' => $transferableEarned,
                    'available_balance' => max(0, $transferableEarned - $processing - $paid),
                    'processing_amount' => $processing,
                    'paid_amount' => $paid,
                    'delivered_count' => (clone $deliveredOrders)->count(),
                ],
                'payouts_enabled' => (bool) config('services.gopam_payout.enabled')
                    && filled(config('services.xendit.secret_key')),
                'minimum_withdrawal' => (int) config('services.gopam_payout.minimum_withdrawal', 10000),
                'channels' => $channels->all(),
                'accounts' => $courier->payoutAccounts()
                    ->where('is_active', true)
                    ->orderByDesc('is_default')
                    ->latest('id')
                    ->get()
                    ->map(fn (CourierPayoutAccount $account): array => $this->accountData($account))
                    ->values(),
                'deliveries' => (clone $deliveredOrders)
                    ->latest('delivered_at')
                    ->limit(30)
                    ->get(['id', 'code', 'courier_earning', 'payment_method', 'delivered_at'])
                    ->map(fn ($order): array => [
                        'id' => $order->id,
                        'code' => $order->code,
                        'amount' => (int) $order->courier_earning,
                        'payment_method' => $order->payment_method,
                        'delivered_at' => $order->delivered_at?->toIso8601String(),
                    ])
                    ->values(),
                'payouts' => $courier->payouts()
                    ->with('payoutAccount')
                    ->latest('id')
                    ->limit(30)
                    ->get()
                    ->map(fn (CourierPayout $payout): array => $this->payoutData($payout))
                    ->values(),
            ],
        ]);
    }

    public function storeAccount(Request $request, CourierPayoutChannels $channels): JsonResponse
    {
        $data = $request->validate([
            'channel_code' => ['required', 'string', 'max:40'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:50'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $channel = $channels->find($data['channel_code']);
        if ($channel === null) {
            throw ValidationException::withMessages([
                'channel_code' => ['Bank atau e-wallet belum didukung untuk payout.'],
            ]);
        }

        $accountNumber = preg_replace('/\D+/', '', $data['account_number']) ?? '';
        if ($channel['type'] === 'e_wallet' && str_starts_with($accountNumber, '62')) {
            $accountNumber = '0'.substr($accountNumber, 2);
        }
        $minDigits = $channel['type'] === 'e_wallet' ? 9 : 5;
        $maxDigits = $channel['type'] === 'e_wallet' ? 15 : 34;
        if (strlen($accountNumber) < $minDigits || strlen($accountNumber) > $maxDigits) {
            throw ValidationException::withMessages([
                'account_number' => [$channel['type'] === 'e_wallet'
                    ? 'Nomor e-wallet harus berisi 9 sampai 15 angka.'
                    : 'Nomor rekening harus berisi 5 sampai 34 angka.'],
            ]);
        }

        $courier = $this->courier($request);
        $account = DB::transaction(function () use ($courier, $data, $channel, $accountNumber): CourierPayoutAccount {
            $lockedCourier = Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
            $accountHash = hash('sha256', $accountNumber);
            $duplicate = $lockedCourier->payoutAccounts()
                ->where('channel_code', $channel['code'])
                ->where('account_number_hash', $accountHash)
                ->where('is_active', true)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'account_number' => ['Tujuan pencairan ini sudah tersimpan.'],
                ]);
            }

            $isDefault = (bool) ($data['is_default'] ?? false)
                || ! $lockedCourier->payoutAccounts()->where('is_active', true)->exists();
            if ($isDefault) {
                $lockedCourier->payoutAccounts()->where('is_active', true)->update(['is_default' => false]);
            }

            return $lockedCourier->payoutAccounts()->create([
                'channel_code' => $channel['code'],
                'channel_type' => $channel['type'],
                'channel_name' => $channel['name'],
                'account_holder_name' => trim($data['account_holder_name']),
                'account_number' => $accountNumber,
                'account_number_hash' => $accountHash,
                'account_number_last_four' => substr($accountNumber, -4),
                'is_default' => $isDefault,
                'is_active' => true,
            ]);
        });

        return response()->json(['data' => $this->accountData($account)], 201);
    }

    public function deleteAccount(Request $request, CourierPayoutAccount $account): JsonResponse
    {
        $courier = $this->courier($request);
        abort_unless($account->courier_id === $courier->id, 404);

        if ($account->payouts()->where('status', 'processing')->exists()) {
            return response()->json([
                'message' => 'Tujuan ini tidak dapat dihapus selama pencairan masih diproses.',
            ], 409);
        }

        DB::transaction(function () use ($courier, $account): void {
            Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
            $lockedAccount = CourierPayoutAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            $wasDefault = $lockedAccount->is_default;
            $lockedAccount->forceFill(['is_active' => false, 'is_default' => false])->save();

            if ($wasDefault) {
                $courier->payoutAccounts()
                    ->where('is_active', true)
                    ->latest('id')
                    ->first()
                    ?->forceFill(['is_default' => true])
                    ?->save();
            }
        });

        return response()->json(['message' => 'Tujuan pencairan dihapus dari daftar aktif.']);
    }

    public function withdraw(
        Request $request,
        CourierPayoutChannels $channels,
        XenditPayoutGateway $gateway,
    ): JsonResponse {
        if (! config('services.gopam_payout.enabled') || blank(config('services.xendit.secret_key'))) {
            return response()->json([
                'message' => 'Pencairan belum diaktifkan. Admin perlu menghubungkan akun payout Xendit di server.',
            ], 503);
        }

        $minimum = (int) config('services.gopam_payout.minimum_withdrawal', 10000);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.$minimum],
            'payout_account_id' => ['required', 'integer'],
        ]);
        $idempotencyKey = trim((string) $request->header('Idempotency-Key'));
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => ['Kunci transaksi pencairan tidak valid. Muat ulang halaman lalu coba lagi.'],
            ]);
        }

        $courier = $this->courier($request);
        [$payout, $lockedCourier, $account, $isNew] = DB::transaction(function () use (
            $courier,
            $data,
            $idempotencyKey,
        ): array {
            $lockedCourier = Courier::query()->whereKey($courier->id)->lockForUpdate()->firstOrFail();
            $existing = $lockedCourier->payouts()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return [$existing->load('payoutAccount'), $lockedCourier, null, false];
            }

            if ($lockedCourier->payouts()->where('status', 'processing')->exists()) {
                throw ValidationException::withMessages([
                    'amount' => ['Tunggu pencairan sebelumnya selesai sebelum mengajukan pencairan baru.'],
                ]);
            }

            $account = $lockedCourier->payoutAccounts()
                ->whereKey($data['payout_account_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            if (blank($lockedCourier->home_address)) {
                throw ValidationException::withMessages([
                    'profile' => ['Lengkapi alamat domisili kurir sebelum mengajukan pencairan.'],
                ]);
            }

            $earned = (int) $lockedCourier->orders()
                ->where('status', 'delivered')
                ->where('payment_method', '!=', 'cash')
                ->sum('courier_earning');
            $reserved = (int) $lockedCourier->payouts()
                ->whereIn('status', ['processing', 'succeeded'])
                ->sum('amount');
            if ((int) $data['amount'] > max(0, $earned - $reserved)) {
                throw ValidationException::withMessages([
                    'amount' => ['Saldo tersedia tidak mencukupi untuk pencairan ini.'],
                ]);
            }

            $referenceId = 'GP-WD-'.str_replace('-', '', (string) Str::uuid());
            $payout = $lockedCourier->payouts()->create([
                'courier_payout_account_id' => $account->id,
                'amount' => (int) $data['amount'],
                'status' => 'processing',
                'provider' => 'xendit',
                'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'provider_idempotency_key' => $referenceId,
                'requested_at' => now(),
            ]);

            return [$payout->load('payoutAccount'), $lockedCourier, $account, true];
        });

        if (! $isNew) {
            return response()->json(['data' => $this->payoutData($payout)], 200);
        }

        $channel = $channels->find($account->channel_code);
        if ($channel === null) {
            $this->finishPayout($payout, 'failed', 'UNSUPPORTED_CHANNEL');

            return response()->json(['message' => 'Tujuan pencairan tidak didukung.'], 422);
        }

        try {
            $providerResponse = $gateway->create($payout, $lockedCourier, $account, $channel);
        } catch (ConnectionException) {
            report(new \RuntimeException('Xendit payout connection timed out for '.$payout->reference_id));

            return response()->json([
                'message' => 'Permintaan diterima server dan sedang menunggu konfirmasi penyedia payout.',
                'data' => $this->payoutData($payout->fresh('payoutAccount')),
            ], 202);
        } catch (RequestException $exception) {
            $providerResponse = $exception->response;
            if ($providerResponse->serverError() || $providerResponse->status() === 429) {
                return response()->json([
                    'message' => 'Permintaan sedang menunggu konfirmasi penyedia payout.',
                    'data' => $this->payoutData($payout->fresh('payoutAccount')),
                ], 202);
            }

            $failureCode = $providerResponse->json('error_code')
                ?? $providerResponse->json('errors.0.code')
                ?? 'PAYOUT_REJECTED';
            $this->finishPayout($payout, 'failed', (string) $failureCode);

            return response()->json([
                'message' => 'Penyedia menolak pencairan. Periksa detail rekening atau e-wallet lalu coba lagi.',
            ], 422);
        }

        $payout = $this->applyProviderState($payout, $providerResponse);

        return response()->json([
            'message' => $payout->status === 'succeeded'
                ? 'Pencairan berhasil.'
                : 'Pencairan sedang diproses oleh penyedia.',
            'data' => $this->payoutData($payout->load('payoutAccount')),
        ], 202);
    }

    public function webhook(Request $request): JsonResponse
    {
        $expectedToken = (string) config('services.xendit.callback_token');
        $providedToken = (string) $request->header('x-callback-token');
        if ($expectedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json(['message' => 'Webhook tidak terverifikasi.'], 401);
        }

        $data = $request->input('data');
        if (! is_array($data) || ! isset($data['reference_id'], $data['status'])) {
            return response()->json(['message' => 'Data webhook payout tidak lengkap.'], 422);
        }

        try {
            $payload = $request->all();
            WebhookEvent::query()->create([
                'source' => 'payout',
                'event' => mb_substr((string) $request->input('event', ''), 0, 120),
                'reference' => mb_substr((string) $data['reference_id'], 0, 120),
                'verified' => true,
                'status_code' => 200,
                'payload_hash' => hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: ''),
                'received_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $payout = CourierPayout::query()
            ->where('reference_id', $data['reference_id'])
            ->when(isset($data['payout_id']), fn ($query) => $query->orWhere('provider_payout_id', $data['payout_id']))
            ->first();
        if ($payout === null) {
            $restaurantPayout = app(RestaurantWalletService::class)->applyWebhook(
                $data,
                (string) $request->input('event', ''),
            );
            if ($restaurantPayout === null) {
                return response()->json(['message' => 'Referensi payout tidak ditemukan.'], 404);
            }

            return response()->json(['received' => true, 'status' => $restaurantPayout->status]);
        }

        $event = (string) $request->input('event', '');
        $status = match ($event) {
            'v3_payout.succeeded' => 'succeeded',
            'v3_payout.reversed' => 'reversed',
            'v3_payout.failed', 'v3_payout.rejected' => 'failed',
            default => 'processing',
        };
        $payout = $this->finishPayout(
            $payout,
            $status,
            isset($data['failure_code']) ? (string) $data['failure_code'] : null,
            isset($data['payout_id']) ? (string) $data['payout_id'] : null,
            (string) $data['status'],
        );

        return response()->json(['received' => true, 'status' => $payout->status]);
    }

    private function courier(Request $request): Courier
    {
        return Courier::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function accountData(CourierPayoutAccount $account): array
    {
        return [
            'id' => $account->id,
            'channel_code' => $account->channel_code,
            'channel_name' => $account->channel_name,
            'channel_type' => $account->channel_type,
            'account_holder_name' => $account->account_holder_name,
            'account_number_masked' => '•••• '.$account->account_number_last_four,
            'is_default' => $account->is_default,
        ];
    }

    /** @return array<string, mixed> */
    private function payoutData(CourierPayout $payout): array
    {
        return [
            'id' => $payout->id,
            'reference_id' => $payout->reference_id,
            'amount' => (int) $payout->amount,
            'status' => $payout->status,
            'failure_code' => $payout->failure_code,
            'requested_at' => $payout->requested_at?->toIso8601String(),
            'completed_at' => $payout->completed_at?->toIso8601String(),
            'account' => $payout->payoutAccount === null ? null : [
                'channel_name' => $payout->payoutAccount->channel_name,
                'account_number_masked' => '•••• '.$payout->payoutAccount->account_number_last_four,
            ],
        ];
    }

    /** @param array<string, mixed> $providerResponse */
    private function applyProviderState(CourierPayout $payout, array $providerResponse): CourierPayout
    {
        $status = match (strtoupper((string) ($providerResponse['status'] ?? ''))) {
            'SUCCEEDED' => 'succeeded',
            'REVERSED' => 'reversed',
            'FAILED', 'REJECTED', 'CANCELLED', 'EXPIRED' => 'failed',
            default => 'processing',
        };

        return $this->finishPayout(
            $payout,
            $status,
            isset($providerResponse['failure_code']) ? (string) $providerResponse['failure_code'] : null,
            isset($providerResponse['payout_id']) ? (string) $providerResponse['payout_id'] : null,
            isset($providerResponse['status']) ? (string) $providerResponse['status'] : null,
        );
    }

    private function finishPayout(
        CourierPayout $payout,
        string $status,
        ?string $failureCode = null,
        ?string $providerPayoutId = null,
        ?string $providerStatus = null,
    ): CourierPayout {
        return DB::transaction(function () use (
            $payout,
            $status,
            $failureCode,
            $providerPayoutId,
            $providerStatus,
        ): CourierPayout {
            $lockedPayout = CourierPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $terminal = ['succeeded', 'failed', 'reversed'];
            $canChangeStatus = ! in_array($lockedPayout->status, $terminal, true)
                || ($status === 'reversed' && $lockedPayout->status === 'succeeded');
            $updates = [
                'provider_status' => $providerStatus ?? $lockedPayout->provider_status,
                'provider_payout_id' => $providerPayoutId ?? $lockedPayout->provider_payout_id,
            ];

            if ($canChangeStatus) {
                $updates['status'] = $status;
                $updates['failure_code'] = $failureCode;
                $updates['completed_at'] = in_array($status, $terminal, true)
                    ? ($lockedPayout->completed_at ?? now())
                    : null;
            }

            $lockedPayout->forceFill($updates)->save();

            return $lockedPayout->refresh();
        });
    }
}
