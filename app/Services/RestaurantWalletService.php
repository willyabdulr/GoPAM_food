<?php

namespace App\Services;

use App\Models\Restaurant;
use App\Models\RestaurantPayout;
use App\Models\RestaurantPayoutAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RestaurantWalletService
{
    /** @return array<string, mixed> */
    public function snapshot(Restaurant $restaurant, CourierPayoutChannels $channels): array
    {
        $digitalReceipts = $this->digitalReceipts($restaurant);
        $summary = $this->summary($restaurant);
        $receivedOrders = $restaurant->orders()
            ->where(function (Builder $query) use ($digitalReceipts): void {
                $query->whereNotNull('cod_restaurant_paid_at')
                    ->orWhereIn('id', (clone $digitalReceipts)->select('food_orders.id'));
            })
            ->latest('id')
            ->limit(30)
            ->get([
                'id', 'code', 'customer_name', 'payment_method', 'item_subtotal',
                'discount_amount', 'cod_restaurant_paid_at', 'delivered_at',
            ]);

        return [
            'summary' => $summary,
            'payouts_enabled' => (bool) config('services.gopam_payout.enabled')
                && filled(config('services.xendit.secret_key')),
            'minimum_withdrawal' => (int) config('services.gopam_payout.minimum_withdrawal', 10000),
            'channels' => $channels->all(),
            'accounts' => $restaurant->payoutAccounts()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->latest('id')
                ->get()
                ->map(fn (RestaurantPayoutAccount $account): array => $this->accountData($account))
                ->values()
                ->all(),
            'receipts' => $receivedOrders->map(fn ($order): array => [
                'id' => $order->id,
                'code' => $order->code,
                'customer_name' => $order->customer_name,
                'payment_method' => $order->payment_method,
                'amount' => max(0, (int) $order->item_subtotal - (int) $order->discount_amount),
                'discount_amount' => (int) $order->discount_amount,
                'settlement_type' => $order->payment_method === 'cash' ? 'cash' : 'digital',
                'received_at' => ($order->cod_restaurant_paid_at ?? $order->delivered_at)?->toIso8601String(),
            ])->all(),
            'expenses' => $restaurant->expenses()
                ->latest('business_date')
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn ($expense): array => [
                    'id' => $expense->id,
                    'business_date' => $expense->business_date->toDateString(),
                    'description' => $expense->description,
                    'amount' => (int) $expense->amount,
                ])->all(),
            'payouts' => $restaurant->payouts()
                ->with('payoutAccount')
                ->latest('id')
                ->limit(30)
                ->get()
                ->map(fn (RestaurantPayout $payout): array => $this->payoutData($payout))
                ->all(),
        ];
    }

    /** @return array<string, int> */
    public function summary(Restaurant $restaurant): array
    {
        $cashReceipts = $restaurant->orders()->whereNotNull('cod_restaurant_paid_at');
        $digitalReceipts = $this->digitalReceipts($restaurant);
        $netRestaurantIncome = DB::raw('item_subtotal - discount_amount');
        $cashReceived = (int) (clone $cashReceipts)->sum($netRestaurantIncome);
        $digitalReceived = (int) (clone $digitalReceipts)->sum($netRestaurantIncome);
        $payouts = $restaurant->payouts();
        $processing = (int) (clone $payouts)->where('status', 'processing')->sum('amount');
        $paid = (int) (clone $payouts)->where('status', 'succeeded')->sum('amount');

        return [
            'total_received' => $cashReceived + $digitalReceived,
            'cash_received_total' => $cashReceived,
            'digital_received_total' => $digitalReceived,
            'available_balance' => max(0, $digitalReceived - $processing - $paid),
            'processing_amount' => $processing,
            'paid_amount' => $paid,
            'today_received_total' => (int) (clone $cashReceipts)
                ->whereDate('cod_restaurant_paid_at', today())->sum($netRestaurantIncome)
                + (int) (clone $digitalReceipts)
                    ->whereDate('delivered_at', today())->sum($netRestaurantIncome),
            'received_order_count' => (clone $cashReceipts)->count() + (clone $digitalReceipts)->count(),
        ];
    }

    /** @return array<string, int> */
    public function dailyReceivedTotals(Restaurant $restaurant, string $fromDate, string $toDate): array
    {
        $cashByDate = $restaurant->orders()
            ->whereNotNull('cod_restaurant_paid_at')
            ->whereBetween(DB::raw('DATE(cod_restaurant_paid_at)'), [$fromDate, $toDate])
            ->selectRaw('DATE(cod_restaurant_paid_at) as receipt_date, SUM(item_subtotal - discount_amount) as receipt_total')
            ->groupBy('receipt_date')
            ->pluck('receipt_total', 'receipt_date');
        $digitalByDate = $this->digitalReceipts($restaurant)
            ->whereBetween(DB::raw('DATE(delivered_at)'), [$fromDate, $toDate])
            ->selectRaw('DATE(delivered_at) as receipt_date, SUM(item_subtotal - discount_amount) as receipt_total')
            ->groupBy('receipt_date')
            ->pluck('receipt_total', 'receipt_date');
        $totals = [];

        foreach ($cashByDate as $date => $amount) {
            $totals[(string) $date] = (int) $amount;
        }
        foreach ($digitalByDate as $date => $amount) {
            $totals[(string) $date] = ($totals[(string) $date] ?? 0) + (int) $amount;
        }

        return $totals;
    }

    /** @return list<array{date: string, label: string, income: int, expenses: int, net: int}> */
    public function dailyProfitLoss(Restaurant $restaurant, int $days = 7): array
    {
        $from = today()->subDays(max(0, $days - 1));
        $to = today();
        $fromDate = $from->toDateString();
        $toDate = $to->toDateString();
        $incomeByDate = $this->dailyReceivedTotals($restaurant, $fromDate, $toDate);
        $expensesByDate = $restaurant->expenses()
            ->whereBetween('business_date', [$fromDate, $toDate])
            ->selectRaw('business_date, SUM(amount) as expenses_total')
            ->groupBy('business_date')
            ->pluck('expenses_total', 'business_date');

        return collect(range(max(0, $days - 1), 0))
            ->map(function (int $daysAgo) use ($incomeByDate, $expensesByDate): array {
                $date = today()->subDays($daysAgo)->toDateString();
                $income = (int) ($incomeByDate[$date] ?? 0);
                $expenses = (int) ($expensesByDate[$date] ?? 0);

                return [
                    'date' => $date,
                    'label' => today()->subDays($daysAgo)->locale('id')->translatedFormat('d M'),
                    'income' => $income,
                    'expenses' => $expenses,
                    'net' => $income - $expenses,
                ];
            })
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $data */
    public function storeAccount(
        Restaurant $restaurant,
        array $data,
        CourierPayoutChannels $channels,
    ): RestaurantPayoutAccount {
        $channel = $channels->find((string) $data['channel_code']);
        if ($channel === null) {
            throw ValidationException::withMessages([
                'channel_code' => ['Bank atau e-wallet belum didukung untuk pencairan.'],
            ]);
        }

        $accountNumber = preg_replace('/\D+/', '', (string) $data['account_number']) ?? '';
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

        return DB::transaction(function () use ($restaurant, $data, $channel, $accountNumber): RestaurantPayoutAccount {
            $lockedRestaurant = Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->firstOrFail();
            $accountHash = hash('sha256', $accountNumber);
            if ($lockedRestaurant->payoutAccounts()
                ->where('channel_code', $channel['code'])
                ->where('account_number_hash', $accountHash)
                ->where('is_active', true)
                ->exists()) {
                throw ValidationException::withMessages([
                    'account_number' => ['Tujuan pencairan ini sudah tersimpan.'],
                ]);
            }

            $isDefault = (bool) ($data['is_default'] ?? false)
                || ! $lockedRestaurant->payoutAccounts()->where('is_active', true)->exists();
            if ($isDefault) {
                $lockedRestaurant->payoutAccounts()->where('is_active', true)->update(['is_default' => false]);
            }

            return $lockedRestaurant->payoutAccounts()->create([
                'channel_code' => $channel['code'],
                'channel_type' => $channel['type'],
                'channel_name' => $channel['name'],
                'account_holder_name' => trim((string) $data['account_holder_name']),
                'account_number' => $accountNumber,
                'account_number_hash' => $accountHash,
                'account_number_last_four' => substr($accountNumber, -4),
                'is_default' => $isDefault,
                'is_active' => true,
            ]);
        });
    }

    public function deleteAccount(Restaurant $restaurant, RestaurantPayoutAccount $account): void
    {
        if ($account->payouts()->where('status', 'processing')->exists()) {
            throw ValidationException::withMessages([
                'account' => ['Tujuan ini tidak dapat dihapus selama pencairan masih diproses.'],
            ]);
        }

        DB::transaction(function () use ($restaurant, $account): void {
            Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->firstOrFail();
            $lockedAccount = RestaurantPayoutAccount::query()->whereKey($account->id)->lockForUpdate()->firstOrFail();
            abort_unless($lockedAccount->restaurant_id === $restaurant->id, 404);
            $wasDefault = $lockedAccount->is_default;
            $lockedAccount->forceFill(['is_active' => false, 'is_default' => false])->save();

            if ($wasDefault) {
                $restaurant->payoutAccounts()
                    ->where('is_active', true)
                    ->latest('id')
                    ->first()
                    ?->forceFill(['is_default' => true])
                    ?->save();
            }
        });
    }

    /** @return array{payout: RestaurantPayout, accepted: bool} */
    public function requestPayout(
        Restaurant $restaurant,
        int $amount,
        int $accountId,
        string $idempotencyKey,
        CourierPayoutChannels $channels,
        XenditPayoutGateway $gateway,
    ): array {
        if (! config('services.gopam_payout.enabled') || blank(config('services.xendit.secret_key'))) {
            throw ValidationException::withMessages([
                'payout' => ['Pencairan belum aktif. Admin perlu menghubungkan akun payout Xendit di server.'],
            ]);
        }
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 100) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => ['Kunci transaksi pencairan tidak valid. Muat ulang halaman lalu coba lagi.'],
            ]);
        }

        [$payout, $account, $isNew] = DB::transaction(function () use (
            $restaurant,
            $amount,
            $accountId,
            $idempotencyKey,
        ): array {
            $lockedRestaurant = Restaurant::query()->whereKey($restaurant->id)->lockForUpdate()->firstOrFail();
            $existing = $lockedRestaurant->payouts()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing !== null) {
                return [$existing->load('payoutAccount'), null, false];
            }

            if ($lockedRestaurant->payouts()->where('status', 'processing')->exists()) {
                throw ValidationException::withMessages([
                    'amount' => ['Tunggu pencairan sebelumnya selesai sebelum mengajukan pencairan baru.'],
                ]);
            }

            $account = $lockedRestaurant->payoutAccounts()
                ->whereKey($accountId)
                ->where('is_active', true)
                ->lockForUpdate()
                ->firstOrFail();
            if (blank($lockedRestaurant->phone) || blank($lockedRestaurant->address) || blank($lockedRestaurant->city)) {
                throw ValidationException::withMessages([
                    'profile' => ['Lengkapi nomor telepon dan alamat restoran sebelum mencairkan saldo.'],
                ]);
            }

            $earned = (int) $this->digitalReceipts($lockedRestaurant)
                ->sum(DB::raw('food_orders.item_subtotal - food_orders.discount_amount'));
            $reserved = (int) $lockedRestaurant->payouts()
                ->whereIn('status', ['processing', 'succeeded'])
                ->sum('amount');
            if ($amount > max(0, $earned - $reserved)) {
                throw ValidationException::withMessages([
                    'amount' => ['Saldo digital yang sudah masuk tidak mencukupi untuk pencairan ini.'],
                ]);
            }

            $referenceId = 'GP-RW-'.str_replace('-', '', (string) Str::uuid());
            $payout = $lockedRestaurant->payouts()->create([
                'restaurant_payout_account_id' => $account->id,
                'amount' => $amount,
                'status' => 'processing',
                'provider' => 'xendit',
                'reference_id' => $referenceId,
                'idempotency_key' => $idempotencyKey,
                'provider_idempotency_key' => $referenceId,
                'requested_at' => now(),
            ]);

            return [$payout->load('payoutAccount'), $account, true];
        });

        if (! $isNew) {
            return ['payout' => $payout, 'accepted' => true];
        }

        $channel = $channels->find($account->channel_code);
        if ($channel === null) {
            $this->finishPayout($payout, 'failed', 'UNSUPPORTED_CHANNEL');
            throw ValidationException::withMessages(['channel' => ['Tujuan pencairan tidak didukung.']]);
        }

        try {
            $response = $gateway->createForRestaurant($payout, $restaurant, $account, $channel);
        } catch (ConnectionException) {
            report(new \RuntimeException('Xendit restaurant payout connection timed out for '.$payout->reference_id));

            return ['payout' => $payout->fresh('payoutAccount'), 'accepted' => true];
        } catch (RequestException $exception) {
            $providerResponse = $exception->response;
            if ($providerResponse->serverError() || $providerResponse->status() === 429) {
                return ['payout' => $payout->fresh('payoutAccount'), 'accepted' => true];
            }

            $this->finishPayout(
                $payout,
                'failed',
                (string) ($providerResponse->json('error_code') ?? 'PAYOUT_REJECTED'),
            );
            throw ValidationException::withMessages([
                'payout' => ['Penyedia menolak pencairan. Periksa detail rekening atau e-wallet.'],
            ]);
        }

        $payout = $this->applyProviderState($payout, $response);

        return ['payout' => $payout->load('payoutAccount'), 'accepted' => true];
    }

    /** @param array<string, mixed> $data */
    public function applyWebhook(array $data, string $event): ?RestaurantPayout
    {
        $payout = RestaurantPayout::query()
            ->where(fn (Builder $query) => $query
                ->where('reference_id', $data['reference_id'] ?? '')
                ->when(isset($data['payout_id']), fn (Builder $inner) => $inner->orWhere('provider_payout_id', $data['payout_id'])))
            ->first();
        if ($payout === null) {
            return null;
        }

        $status = match ($event) {
            'v3_payout.succeeded' => 'succeeded',
            'v3_payout.reversed' => 'reversed',
            'v3_payout.failed', 'v3_payout.rejected' => 'failed',
            default => 'processing',
        };

        return $this->finishPayout(
            $payout,
            $status,
            isset($data['failure_code']) ? (string) $data['failure_code'] : null,
            isset($data['payout_id']) ? (string) $data['payout_id'] : null,
            isset($data['status']) ? (string) $data['status'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function accountData(RestaurantPayoutAccount $account): array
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
    public function payoutData(RestaurantPayout $payout): array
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

    private function digitalReceipts(Restaurant $restaurant): HasMany
    {
        return $restaurant->orders()
            ->where('status', 'delivered')
            ->where('payment_method', '!=', 'cash')
            ->where('payment_status', 'paid')
            ->whereHas('payment', fn (Builder $query) => $query
                ->where('status', 'paid')
                ->where('provider', '!=', 'GoPAM Demo'));
    }

    /** @param array<string, mixed> $response */
    private function applyProviderState(RestaurantPayout $payout, array $response): RestaurantPayout
    {
        $status = match (strtoupper((string) ($response['status'] ?? ''))) {
            'SUCCEEDED' => 'succeeded',
            'REVERSED' => 'reversed',
            'FAILED', 'REJECTED', 'CANCELLED', 'EXPIRED' => 'failed',
            default => 'processing',
        };

        return $this->finishPayout(
            $payout,
            $status,
            isset($response['failure_code']) ? (string) $response['failure_code'] : null,
            isset($response['payout_id']) ? (string) $response['payout_id'] : null,
            isset($response['status']) ? (string) $response['status'] : null,
        );
    }

    private function finishPayout(
        RestaurantPayout $payout,
        string $status,
        ?string $failureCode = null,
        ?string $providerPayoutId = null,
        ?string $providerStatus = null,
    ): RestaurantPayout {
        return DB::transaction(function () use ($payout, $status, $failureCode, $providerPayoutId, $providerStatus): RestaurantPayout {
            $lockedPayout = RestaurantPayout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();
            $terminal = ['succeeded', 'failed', 'reversed'];
            $canChange = ! in_array($lockedPayout->status, $terminal, true)
                || ($status === 'reversed' && $lockedPayout->status === 'succeeded');
            $updates = [
                'provider_status' => $providerStatus ?? $lockedPayout->provider_status,
                'provider_payout_id' => $providerPayoutId ?? $lockedPayout->provider_payout_id,
            ];
            if ($canChange) {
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
