<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Services\ReportDateRange;
use App\Services\XlsxWorkbook;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, ReportDateRange $dateRange): View
    {
        $restaurant = $this->ownedRestaurant($request);
        $range = $dateRange->fromRequest($request);
        $orders = $restaurant->orders()->whereBetween('created_at', [$range['from'], $range['to']]);
        $payouts = $restaurant->payouts()->whereBetween('requested_at', [$range['from'], $range['to']]);

        return view('reports.index', [
            'restaurant' => $restaurant,
            'from' => $range['from']->toDateString(),
            'to' => $range['to']->toDateString(),
            'summary' => [
                'orders' => (clone $orders)->count(),
                'delivered' => (clone $orders)->where('status', 'delivered')->count(),
                'cancelled' => (clone $orders)->where('status', 'cancelled')->count(),
                'delivered_sales' => (int) (clone $orders)->where('status', 'delivered')->sum('item_subtotal'),
                'payout_processing' => (int) (clone $payouts)->where('status', 'processing')->sum('amount'),
                'payout_succeeded' => (int) (clone $payouts)->where('status', 'succeeded')->sum('amount'),
            ],
        ]);
    }

    public function download(Request $request, ReportDateRange $dateRange, XlsxWorkbook $workbook): StreamedResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        $range = $dateRange->fromRequest($request);
        $from = $range['from'];
        $to = $range['to'];
        $orders = $restaurant->orders()
            ->whereBetween('created_at', [$from, $to])
            ->with(['payment'])
            ->oldest('created_at')
            ->get();
        $payouts = $restaurant->payouts()
            ->whereBetween('requested_at', [$from, $to])
            ->oldest('requested_at')
            ->get();
        $payments = Payment::query()
            ->whereHas('order', fn ($query) => $query->where('restaurant_id', $restaurant->id)
                ->whereBetween('created_at', [$from, $to]))
            ->with('order:id,code,created_at')
            ->oldest('created_at')
            ->get();
        $menuSales = OrderItem::query()
            ->join('food_orders', 'food_orders.id', '=', 'order_items.food_order_id')
            ->where('food_orders.restaurant_id', $restaurant->id)
            ->whereBetween('food_orders.created_at', [$from, $to])
            ->where('food_orders.status', 'delivered')
            ->selectRaw('order_items.item_name, SUM(order_items.quantity) as units_sold, SUM(order_items.line_total) as gross_sales, COUNT(DISTINCT order_items.food_order_id) as order_count')
            ->groupBy('order_items.item_name')
            ->orderByDesc('gross_sales')
            ->get();

        $summary = [
            ['Indikator', 'Nilai', 'Keterangan'],
            ['Nama restoran', $restaurant->name, ''],
            ['Periode', $from->toDateString().' sampai '.$to->toDateString(), 'Tanggal pesanan dibuat, kecuali pencairan yang memakai tanggal permintaan'],
            ['Jumlah pesanan', $orders->count(), 'Semua status pesanan'],
            ['Pesanan selesai', $orders->where('status', 'delivered')->count(), 'Status delivered'],
            ['Pesanan dibatalkan', $orders->where('status', 'cancelled')->count(), 'Status cancelled'],
            ['Subtotal menu pesanan selesai', (int) $orders->where('status', 'delivered')->sum('item_subtotal'), 'Belum termasuk ongkir dan biaya layanan'],
            ['Pencairan diproses', (int) $payouts->where('status', 'processing')->sum('amount'), 'Pencairan dengan status processing'],
            ['Pencairan berhasil', (int) $payouts->where('status', 'succeeded')->sum('amount'), 'Pencairan dengan status succeeded'],
        ];

        $dailyRows = [['Tanggal', 'Semua pesanan', 'Pesanan selesai', 'Pesanan dibatalkan', 'Subtotal menu selesai', 'Nilai pesanan non-batal']];
        foreach ($orders->groupBy(fn ($order): string => $order->created_at->toDateString()) as $date => $dailyOrders) {
            $dailyRows[] = [
                $date,
                $dailyOrders->count(),
                $dailyOrders->where('status', 'delivered')->count(),
                $dailyOrders->where('status', 'cancelled')->count(),
                (int) $dailyOrders->where('status', 'delivered')->sum('item_subtotal'),
                (int) $dailyOrders->where('status', '!=', 'cancelled')->sum('grand_total'),
            ];
        }

        $orderRows = [[
            'Kode pesanan', 'Dibuat', 'Pelanggan', 'Telepon pelanggan', 'Status pesanan',
            'Metode pembayaran', 'Status pembayaran', 'Subtotal menu', 'Ongkir',
            'Biaya layanan', 'Diskon', 'Total pesanan', 'Selesai pada',
        ]];
        foreach ($orders as $order) {
            $orderRows[] = [
                $order->code,
                $this->dateText($order->created_at),
                $order->customer_name,
                $order->customer_phone,
                $order->status,
                $order->payment_method,
                $order->payment_status,
                (int) $order->item_subtotal,
                (int) $order->delivery_fee,
                (int) $order->service_fee,
                (int) $order->discount_amount,
                (int) $order->grand_total,
                $this->dateText($order->delivered_at),
            ];
        }

        $menuRows = [['Nama menu', 'Jumlah terjual', 'Jumlah pesanan', 'Nilai penjualan']];
        foreach ($menuSales as $item) {
            $menuRows[] = [$item->item_name, (int) $item->units_sold, (int) $item->order_count, (int) $item->gross_sales];
        }

        $paymentRows = [['Referensi', 'Kode pesanan', 'Pesanan dibuat', 'Metode', 'Penyedia', 'Jumlah', 'Status', 'Dibayar pada']];
        foreach ($payments as $payment) {
            $paymentRows[] = [
                $payment->reference,
                $payment->order?->code,
                $this->dateText($payment->order?->created_at),
                $payment->method,
                $payment->provider,
                (int) $payment->amount,
                $payment->status,
                $this->dateText($payment->paid_at),
            ];
        }

        $payoutRows = [['Referensi', 'Diminta pada', 'Selesai pada', 'Jumlah', 'Status', 'Penyedia', 'Status penyedia', 'Kode gagal']];
        foreach ($payouts as $payout) {
            $payoutRows[] = [
                $payout->reference_id,
                $this->dateText($payout->requested_at),
                $this->dateText($payout->completed_at),
                (int) $payout->amount,
                $payout->status,
                $payout->provider,
                $payout->provider_status,
                $payout->failure_code,
            ];
        }

        $content = $workbook->make([
            ['name' => 'Ringkasan', 'rows' => $summary],
            ['name' => 'Ringkasan Harian', 'rows' => $dailyRows],
            ['name' => 'Pesanan', 'rows' => $orderRows],
            ['name' => 'Penjualan Menu', 'rows' => $menuRows],
            ['name' => 'Pembayaran', 'rows' => $paymentRows],
            ['name' => 'Pencairan', 'rows' => $payoutRows],
        ]);
        $filename = 'gopam-laporan-resto-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx';

        return response()->streamDownload(
            static function () use ($content): void {
                echo $content;
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }

    private function dateText(mixed $date): ?string
    {
        return $date?->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }
}
