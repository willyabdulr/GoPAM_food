<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Services\CourierPayoutChannels;
use App\Services\RestaurantWalletService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TransactionController extends Controller
{
    public function index(
        Request $request,
        RestaurantWalletService $walletService,
        CourierPayoutChannels $channels,
    ): View
    {
        $restaurant = Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
        $payments = Payment::query()
            ->whereHas('order', fn ($query) => $query->where('restaurant_id', $restaurant->id))
            ->with('order.customer')
            ->latest('id');

        $wallet = $walletService->snapshot($restaurant, $channels);

        return view('transactions.index', [
            'restaurant' => $restaurant,
            'wallet' => $wallet,
            'todayRevenue' => $wallet['summary']['today_received_total'],
            'pendingPayments' => (clone $payments)->where('status', 'pending')->count(),
            'payments' => $payments->paginate(12),
        ]);
    }
}
