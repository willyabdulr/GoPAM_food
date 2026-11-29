<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\RestaurantPayoutAccount;
use App\Services\CourierPayoutChannels;
use App\Services\RestaurantWalletService;
use App\Services\XenditPayoutGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class RestaurantWalletController extends Controller
{
    public function storeAccount(
        Request $request,
        RestaurantWalletService $wallet,
        CourierPayoutChannels $channels,
    ): RedirectResponse {
        $data = $request->validate([
            'channel_code' => ['required', 'string', 'max:40'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:50'],
        ]);
        $wallet->storeAccount($this->restaurant($request), $data, $channels);

        return redirect()->route('transactions.index')->with('success', 'Tujuan pencairan berhasil disimpan.');
    }

    public function deleteAccount(
        Request $request,
        RestaurantPayoutAccount $account,
        RestaurantWalletService $wallet,
    ): RedirectResponse {
        $restaurant = $this->restaurant($request);
        abort_unless($account->restaurant_id === $restaurant->id, 404);
        $wallet->deleteAccount($restaurant, $account);

        return redirect()->route('transactions.index')->with('success', 'Tujuan pencairan dihapus.');
    }

    public function withdraw(
        Request $request,
        RestaurantWalletService $wallet,
        CourierPayoutChannels $channels,
        XenditPayoutGateway $gateway,
    ): RedirectResponse {
        $minimum = (int) config('services.gopam_payout.minimum_withdrawal', 10000);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.$minimum],
            'payout_account_id' => ['required', 'integer'],
        ]);
        $result = $wallet->requestPayout(
            $this->restaurant($request),
            (int) $data['amount'],
            (int) $data['payout_account_id'],
            'web-'.Str::uuid(),
            $channels,
            $gateway,
        );
        $message = $result['payout']->status === 'succeeded'
            ? 'Pencairan saldo berhasil.'
            : 'Permintaan pencairan dicatat dan menunggu konfirmasi penyedia.';

        return redirect()->route('transactions.index')->with('success', $message);
    }

    private function restaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
