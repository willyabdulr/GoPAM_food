<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Restaurant;
use App\Models\RestaurantPayoutAccount;
use App\Services\CourierPayoutChannels;
use App\Services\RestaurantWalletService;
use App\Services\XenditPayoutGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class PartnerWalletController extends Controller
{
    public function index(Request $request, RestaurantWalletService $wallet, CourierPayoutChannels $channels): JsonResponse
    {
        $restaurant = $this->restaurant($request);

        return response()->json(['data' => $wallet->snapshot($restaurant, $channels)]);
    }

    public function storeAccount(
        Request $request,
        RestaurantWalletService $wallet,
        CourierPayoutChannels $channels,
    ): JsonResponse {
        $data = $request->validate([
            'channel_code' => ['required', 'string', 'max:40'],
            'account_holder_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:50'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $account = $wallet->storeAccount($this->restaurant($request), $data, $channels);

        return response()->json(['data' => $wallet->accountData($account)], 201);
    }

    public function deleteAccount(
        Request $request,
        RestaurantPayoutAccount $account,
        RestaurantWalletService $wallet,
    ): JsonResponse {
        $restaurant = $this->restaurant($request);
        abort_unless($account->restaurant_id === $restaurant->id, 404);
        $wallet->deleteAccount($restaurant, $account);

        return response()->json(['message' => 'Tujuan pencairan dihapus dari daftar aktif.']);
    }

    public function withdraw(
        Request $request,
        RestaurantWalletService $wallet,
        CourierPayoutChannels $channels,
        XenditPayoutGateway $gateway,
    ): JsonResponse {
        if (! config('services.gopam_payout.enabled') || blank(config('services.xendit.secret_key'))) {
            return response()->json([
                'message' => 'Pencairan belum diaktifkan. Admin perlu menghubungkan API payout Xendit di server.',
            ], 503);
        }

        $minimum = (int) config('services.gopam_payout.minimum_withdrawal', 10000);
        $data = $request->validate([
            'amount' => ['required', 'integer', 'min:'.$minimum],
            'payout_account_id' => ['required', 'integer'],
        ]);
        $result = $wallet->requestPayout(
            $this->restaurant($request),
            (int) $data['amount'],
            (int) $data['payout_account_id'],
            trim((string) $request->header('Idempotency-Key')),
            $channels,
            $gateway,
        );

        return response()->json([
            'data' => $wallet->payoutData($result['payout']),
        ], $result['payout']->status === 'processing' ? 202 : 200);
    }

    private function restaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
