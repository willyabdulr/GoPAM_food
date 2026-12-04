<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\CourierPayout;
use App\Models\FoodOrder;
use App\Models\OrderEvent;
use App\Models\Payment;
use App\Models\RestaurantPayout;
use App\Models\User;
use App\Services\DeliveryTrackingSnapshot;
use App\Services\ReportDateRange;
use App\Services\XlsxWorkbook;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function __construct(private readonly DeliveryTrackingSnapshot $trackingSnapshot) {}

    public function index(Request $request, ReportDateRange $dateRange): View
    {
        $range = $dateRange->fromRequest($request);
        $orders = FoodOrder::query()->whereBetween('created_at', [$range['from'], $range['to']]);
        $payments = Payment::query()->whereBetween('created_at', [$range['from'], $range['to']]);
        $restaurantPayouts = RestaurantPayout::query()->whereBetween('requested_at', [$range['from'], $range['to']]);
        $courierPayouts = CourierPayout::query()->whereBetween('requested_at', [$range['from'], $range['to']]);
        $deliveryOrders = (clone $orders)
            ->where('status', 'delivered')
            ->whereNotNull('delivered_at')
            ->with('restaurant:id,latitude,longitude')
            ->get(['id', 'restaurant_id', 'delivery_latitude', 'delivery_longitude', 'created_at', 'picked_up_at', 'delivered_at', 'eta_latest']);
        $deliveryMetrics = $this->deliveryMetrics($deliveryOrders);

        return view('admin.reports.index', [
            'from' => $range['from']->toDateString(),
            'to' => $range['to']->toDateString(),
            'summary' => [
                'orders' => (clone $orders)->count(),
                'delivered' => (clone $orders)->where('status', 'delivered')->count(),
                'cancelled' => (clone $orders)->where('status', 'cancelled')->count(),
                'order_value' => (int) (clone $orders)->where('status', '!=', 'cancelled')->sum('grand_total'),
                'paid_total' => (int) (clone $payments)->where('status', 'paid')->where('provider', '!=', 'GoPAM Demo')->sum('amount'),
                'processing_payouts' => (clone $restaurantPayouts)->where('status', 'processing')->count()
                    + (clone $courierPayouts)->where('status', 'processing')->count(),
                'new_accounts' => User::query()->whereBetween('created_at', [$range['from'], $range['to']])->count(),
                'average_delivery_minutes' => $deliveryMetrics['average_minutes'],
                'on_time_rate' => $deliveryMetrics['on_time_rate'],
            ],
        ]);
    }

    public function download(Request $request, ReportDateRange $dateRange, XlsxWorkbook $workbook): StreamedResponse
    {
        $range = $dateRange->fromRequest($request);
        $from = $range['from'];
        $to = $range['to'];
        $orders = FoodOrder::query()
            ->whereBetween('created_at', [$from, $to])
            ->with(['customer', 'restaurant.owner', 'courier.user', 'payment'])
            ->oldest('created_at')
            ->get();
        $payments = Payment::query()
            ->whereBetween('created_at', [$from, $to])
            ->with('order.restaurant')
            ->oldest('created_at')
            ->get();
        $restaurantPayouts = RestaurantPayout::query()
            ->whereBetween('requested_at', [$from, $to])
            ->with('restaurant')
            ->oldest('requested_at')
            ->get();
        $courierPayouts = CourierPayout::query()
            ->whereBetween('requested_at', [$from, $to])
            ->with('courier.user')
            ->oldest('requested_at')
            ->get();
        $accounts = User::query()
            ->whereBetween('created_at', [$from, $to])
            ->with(['restaurants:id,user_id,name,city', 'courierProfile:id,user_id,name,vehicle'])
            ->oldest('created_at')
            ->get();

        $orderRows = [[
            'Kode pesanan', 'Dibuat', 'Restoran', 'Pemilik restoran', 'Pelanggan', 'Telepon pelanggan',
            'Kurir', 'Status pesanan', 'Metode pembayaran', 'Status pembayaran', 'Subtotal menu',
            'Ongkir', 'Biaya layanan', 'Diskon', 'Total pesanan', 'Selesai pada',
        ]];
        foreach ($orders as $order) {
            $orderRows[] = [
                $order->code,
                $this->dateText($order->created_at),
                $order->restaurant?->name,
                $order->restaurant?->owner?->name,
                $order->customer_name,
                $order->customer_phone,
                $order->courier?->name,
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

        $paymentRows = [['Referensi', 'Kode pesanan', 'Restoran', 'Metode', 'Penyedia', 'Jumlah', 'Status', 'Dibayar pada', 'Dibuat pada']];
        foreach ($payments as $payment) {
            $paymentRows[] = [
                $payment->reference,
                $payment->order?->code,
                $payment->order?->restaurant?->name,
                $payment->method,
                $payment->provider,
                (int) $payment->amount,
                $payment->status,
                $this->dateText($payment->paid_at),
                $this->dateText($payment->created_at),
            ];
        }

        $restaurantPayoutRows = [['Referensi', 'Restoran', 'Jumlah', 'Status', 'Penyedia', 'Diminta pada', 'Selesai pada', 'Status penyedia', 'Kode gagal']];
        foreach ($restaurantPayouts as $payout) {
            $restaurantPayoutRows[] = [
                $payout->reference_id,
                $payout->restaurant?->name,
                (int) $payout->amount,
                $payout->status,
                $payout->provider,
                $this->dateText($payout->requested_at),
                $this->dateText($payout->completed_at),
                $payout->provider_status,
                $payout->failure_code,
            ];
        }

        $courierPayoutRows = [['Referensi', 'Kurir', 'Email akun', 'Jumlah', 'Status', 'Penyedia', 'Diminta pada', 'Selesai pada', 'Status penyedia', 'Kode gagal']];
        foreach ($courierPayouts as $payout) {
            $courierPayoutRows[] = [
                $payout->reference_id,
                $payout->courier?->name,
                $payout->courier?->user?->email,
                (int) $payout->amount,
                $payout->status,
                $payout->provider,
                $this->dateText($payout->requested_at),
                $this->dateText($payout->completed_at),
                $payout->provider_status,
                $payout->failure_code,
            ];
        }

        $accountRows = [['Nama', 'Email', 'Telepon', 'Peran', 'Status akun', 'Restoran', 'Kota', 'Profil kurir', 'Dibuat pada']];
        foreach ($accounts as $account) {
            $restaurant = $account->restaurants->first();
            $accountRows[] = [
                $account->name,
                $account->email,
                $account->phone,
                $this->roleLabel($account->role),
                $account->is_active ? 'Aktif' : 'Nonaktif',
                $restaurant?->name,
                $restaurant?->city,
                $account->courierProfile?->vehicle,
                $this->dateText($account->created_at),
            ];
        }

        $activityRows = [['Waktu', 'Jenis', 'Aktor', 'Referensi', 'Aktivitas']];
        $activities = collect();
        foreach (AdminActivityLog::query()->with('actor')->whereBetween('created_at', [$from, $to])->get() as $log) {
            $activities->push([
                'at' => $log->created_at,
                'type' => 'Administrasi',
                'actor' => $log->actor?->name ?? 'Administrator dihapus',
                'reference' => $log->subject_type === User::class ? 'Akun #'.$log->subject_id : null,
                'description' => $log->description,
            ]);
        }
        foreach (OrderEvent::query()->with(['order', 'actor'])->whereBetween('created_at', [$from, $to])->get() as $event) {
            $activities->push([
                'at' => $event->created_at,
                'type' => 'Pesanan',
                'actor' => $event->actor?->name ?? 'Sistem',
                'reference' => $event->order?->code,
                'description' => $event->title.($event->description ? ' — '.$event->description : ''),
            ]);
        }
        foreach ($activities->sortBy(fn (array $activity) => $activity['at']?->timestamp ?? 0) as $activity) {
            $activityRows[] = [
                $this->dateText($activity['at']),
                $activity['type'],
                $activity['actor'],
                $activity['reference'],
                $activity['description'],
            ];
        }

        $summaryRows = [
            ['Indikator', 'Nilai', 'Keterangan'],
            ['Periode', $from->toDateString().' sampai '.$to->toDateString(), 'Tanggal pesanan, pembayaran, akun dan aktivitas berdasarkan waktu masing-masing; pencairan berdasarkan waktu permintaan'],
            ['Jumlah pesanan', $orders->count(), 'Semua status'],
            ['Pesanan selesai', $orders->where('status', 'delivered')->count(), 'Status delivered'],
            ['Pesanan dibatalkan', $orders->where('status', 'cancelled')->count(), 'Status cancelled'],
            ['Nilai total pesanan non-batal', (int) $orders->where('status', '!=', 'cancelled')->sum('grand_total'), 'Tidak termasuk pesanan dibatalkan'],
            ['Pembayaran digital terverifikasi', (int) $payments->where('status', 'paid')->where('provider', '!=', 'GoPAM Demo')->sum('amount'), 'Pembayaran simulasi tidak dihitung'],
            ['Rata-rata waktu antar (menit)', $this->deliveryMetrics($orders->where('status', 'delivered'))['average_minutes'] ?? 'Tidak tersedia', 'Dari kurir mengambil hingga mengantar'],
            ['Tiba sesuai ETA (%)', $this->deliveryMetrics($orders->where('status', 'delivered'))['on_time_rate'] ?? 'Tidak tersedia', 'Dibandingkan dengan ETA yang dihitung aplikasi'],
            ['Pencairan restoran', $restaurantPayouts->count(), 'Jumlah permintaan pada periode'],
            ['Pencairan kurir', $courierPayouts->count(), 'Jumlah permintaan pada periode'],
            ['Akun baru', $accounts->count(), 'Akun dibuat pada periode'],
            ['Aktivitas tercatat', $activities->count(), 'Gabungan perubahan administrasi dan aktivitas pesanan'],
        ];

        $deliveryRows = [['Restoran', 'Jumlah pesanan', 'Pesanan selesai', 'Pesanan dibatalkan', 'Tingkat selesai (%)', 'Subtotal menu selesai', 'Rata-rata antar (menit)', 'Tiba sesuai ETA (%)']];
        foreach ($orders->groupBy('restaurant_id') as $restaurantOrders) {
            $restaurantDeliveries = $restaurantOrders->where('status', 'delivered');
            $timedDeliveries = $restaurantDeliveries->filter(fn (FoodOrder $order): bool => $order->picked_up_at !== null && $order->delivered_at !== null);
            $durations = $timedDeliveries->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));
            $etaEvaluated = $restaurantDeliveries->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) !== null);
            $onTime = $etaEvaluated->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) === true)->count();
            $deliveryRows[] = [
                $restaurantOrders->first()?->restaurant?->name ?? 'Restoran dihapus',
                $restaurantOrders->count(),
                $restaurantDeliveries->count(),
                $restaurantOrders->where('status', 'cancelled')->count(),
                $restaurantOrders->count() > 0 ? round($restaurantDeliveries->count() / $restaurantOrders->count() * 100, 1) : 0,
                (int) $restaurantDeliveries->sum('item_subtotal'),
                $durations->isEmpty() ? 0 : (int) round((float) $durations->average()),
                $etaEvaluated->isEmpty() ? null : round($onTime / $etaEvaluated->count() * 100, 1),
            ];
        }

        $courierRows = [['Kurir', 'Pesanan ditangani', 'Pesanan selesai', 'Rata-rata antar (menit)', 'Pendapatan kurir tercatat', 'Tiba sesuai ETA (%)']];
        foreach ($orders->whereNotNull('courier_id')->groupBy('courier_id') as $courierOrders) {
            $courierDeliveries = $courierOrders->where('status', 'delivered');
            $timedDeliveries = $courierDeliveries->filter(fn (FoodOrder $order): bool => $order->picked_up_at !== null && $order->delivered_at !== null);
            $durations = $timedDeliveries->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));
            $etaEvaluated = $courierDeliveries->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) !== null);
            $onTime = $etaEvaluated->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) === true)->count();
            $courierRows[] = [
                $courierOrders->first()?->courier?->name ?? 'Kurir dihapus',
                $courierOrders->count(),
                $courierDeliveries->count(),
                $durations->isEmpty() ? 0 : (int) round((float) $durations->average()),
                (int) $courierDeliveries->sum('courier_earning'),
                $etaEvaluated->isEmpty() ? null : round($onTime / $etaEvaluated->count() * 100, 1),
            ];
        }

        $ordersByDate = $orders->groupBy(fn ($order): string => $order->created_at->toDateString());
        $paymentsByDate = $payments->groupBy(fn ($payment): string => $payment->created_at->toDateString());
        $dailyRows = [['Tanggal', 'Semua pesanan', 'Pesanan selesai', 'Pesanan dibatalkan', 'Nilai pesanan non-batal', 'Pembayaran digital terverifikasi', 'Rata-rata antar (menit)', 'Tiba sesuai ETA (%)']];
        $reportDates = $ordersByDate->keys()->merge($paymentsByDate->keys())->unique()->sort()->values();
        foreach ($reportDates as $date) {
            $dailyOrders = $ordersByDate->get($date, collect());
            $dailyPayments = $paymentsByDate->get($date, collect());
            $dailyDelivered = $dailyOrders->where('status', 'delivered');
            $dailyTimedDeliveries = $dailyDelivered->filter(fn (FoodOrder $order): bool => $order->picked_up_at !== null && $order->delivered_at !== null);
            $dailyDurations = $dailyTimedDeliveries->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));
            $dailyEtaEvaluated = $dailyDelivered->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) !== null);
            $dailyOnTime = $dailyEtaEvaluated->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) === true)->count();
            $dailyRows[] = [
                $date,
                $dailyOrders->count(),
                $dailyOrders->where('status', 'delivered')->count(),
                $dailyOrders->where('status', 'cancelled')->count(),
                (int) $dailyOrders->where('status', '!=', 'cancelled')->sum('grand_total'),
                (int) $dailyPayments->where('status', 'paid')->where('provider', '!=', 'GoPAM Demo')->sum('amount'),
                $dailyDurations->isEmpty() ? 0 : (int) round((float) $dailyDurations->average()),
                $dailyEtaEvaluated->isEmpty() ? null : round($dailyOnTime / $dailyEtaEvaluated->count() * 100, 1),
            ];
        }

        $content = $workbook->make([
            ['name' => 'Ringkasan', 'rows' => $summaryRows],
            ['name' => 'Ringkasan Harian', 'rows' => $dailyRows],
            ['name' => 'Performa Restoran', 'rows' => $deliveryRows],
            ['name' => 'Performa Kurir', 'rows' => $courierRows],
            ['name' => 'Pesanan', 'rows' => $orderRows],
            ['name' => 'Pembayaran', 'rows' => $paymentRows],
            ['name' => 'Pencairan Resto', 'rows' => $restaurantPayoutRows],
            ['name' => 'Pencairan Kurir', 'rows' => $courierPayoutRows],
            ['name' => 'Akun Baru', 'rows' => $accountRows],
            ['name' => 'Aktivitas', 'rows' => $activityRows],
        ]);
        $filename = 'gopam-laporan-admin-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx';

        return response()->streamDownload(
            static function () use ($content): void {
                echo $content;
            },
            $filename,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public function csv(Request $request, ReportDateRange $dateRange): StreamedResponse
    {
        $filters = $request->validate(['dataset' => ['required', Rule::in(['orders', 'payments', 'restaurants', 'couriers', 'activity'])]]);
        $range = $dateRange->fromRequest($request);
        $dataset = $filters['dataset'];
        $from = $range['from'];
        $to = $range['to'];
        $filename = 'gopam-'.$dataset.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($dataset, $from, $to): void {
            $stream = fopen('php://output', 'wb');
            if ($stream === false) {
                return;
            }

            fwrite($stream, "\xEF\xBB\xBF");
            $rows = $this->csvRows($dataset, $from, $to);
            foreach ($rows as $row) {
                fputcsv($stream, array_map($this->safeCsvCell(...), $row), ';', '"', '');
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** @return iterable<array<int, mixed>> */
    private function csvRows(string $dataset, \DateTimeInterface $from, \DateTimeInterface $to): iterable
    {
        if ($dataset === 'orders') {
            yield ['Kode pesanan', 'Tanggal', 'Restoran', 'Pelanggan', 'Kurir', 'Status', 'Status pembayaran', 'Subtotal menu', 'Ongkir', 'Biaya layanan', 'Diskon', 'Total', 'Waktu antar menit', 'Tiba sesuai ETA'];
            foreach (FoodOrder::query()->whereBetween('created_at', [$from, $to])->with(['restaurant', 'courier'])->lazyById(500) as $order) {
                yield [$order->code, $this->dateText($order->created_at), $order->restaurant?->name, $order->customer_name, $order->courier?->name,
                    $order->status, $order->payment_status, (int) $order->item_subtotal, (int) $order->delivery_fee, (int) $order->service_fee,
                    (int) $order->discount_amount, (int) $order->grand_total,
                    $order->picked_up_at && $order->delivered_at ? $order->picked_up_at->diffInMinutes($order->delivered_at) : null,
                    $this->arrivedWithinEstimate($order) === null ? 'Tidak tersedia' : ($this->arrivedWithinEstimate($order) ? 'Ya' : 'Tidak')];
            }

            return;
        }

        if ($dataset === 'payments') {
            yield ['Referensi', 'Kode pesanan', 'Restoran', 'Metode', 'Penyedia', 'Jumlah', 'Status', 'Dibayar pada', 'Dibuat pada'];
            foreach (Payment::query()->whereBetween('created_at', [$from, $to])->with('order.restaurant')->lazyById(500) as $payment) {
                yield [$payment->reference, $payment->order?->code, $payment->order?->restaurant?->name, $payment->method, $payment->provider,
                    (int) $payment->amount, $payment->status, $this->dateText($payment->paid_at), $this->dateText($payment->created_at)];
            }

            return;
        }

        if ($dataset === 'restaurants' || $dataset === 'couriers') {
            $isRestaurant = $dataset === 'restaurants';
            yield $isRestaurant
                ? ['Restoran', 'Jumlah pesanan', 'Selesai', 'Dibatalkan', 'Tingkat selesai (%)', 'Subtotal menu selesai', 'Rata-rata antar (menit)', 'Tiba sesuai ETA (%)']
                : ['Kurir', 'Pesanan ditangani', 'Selesai', 'Rata-rata antar (menit)', 'Pendapatan tercatat', 'Tiba sesuai ETA (%)'];
            $query = FoodOrder::query()->whereBetween('created_at', [$from, $to])
                ->when($isRestaurant, fn ($q) => $q->with('restaurant'))
                ->when(! $isRestaurant, fn ($q) => $q->whereNotNull('courier_id')->with('courier'))
                ->orderBy('id')->get();
            $groupField = $isRestaurant ? 'restaurant_id' : 'courier_id';
            foreach ($query->groupBy($groupField) as $group) {
                $delivered = $group->where('status', 'delivered');
                $timed = $delivered->filter(fn (FoodOrder $order): bool => $order->picked_up_at !== null && $order->delivered_at !== null);
                $durations = $timed->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));
                $etaRows = $delivered->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) !== null);
                $onTime = $etaRows->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) === true)->count();
                $rate = $etaRows->isEmpty() ? null : round($onTime / $etaRows->count() * 100, 1);
                if ($isRestaurant) {
                    yield [$group->first()?->restaurant?->name ?? 'Restoran dihapus', $group->count(), $delivered->count(), $group->where('status', 'cancelled')->count(),
                        round($delivered->count() / max(1, $group->count()) * 100, 1), (int) $delivered->sum('item_subtotal'),
                        $durations->isEmpty() ? null : (int) round((float) $durations->average()), $rate];
                } else {
                    yield [$group->first()?->courier?->name ?? 'Kurir dihapus', $group->count(), $delivered->count(),
                        $durations->isEmpty() ? null : (int) round((float) $durations->average()), (int) $delivered->sum('courier_earning'), $rate];
                }
            }

            return;
        }

        yield ['Waktu', 'Jenis', 'Aktor', 'Referensi', 'Aktivitas'];
        $activities = collect();
        foreach (AdminActivityLog::query()->with('actor')->whereBetween('created_at', [$from, $to])->get() as $log) {
            $activities->push([$log->created_at, 'Administrasi', $log->actor?->name ?? 'Administrator dihapus', $log->subject_type === User::class ? 'Akun #'.$log->subject_id : null, $log->description]);
        }
        foreach (OrderEvent::query()->with(['order', 'actor'])->whereBetween('created_at', [$from, $to])->get() as $event) {
            $activities->push([$event->created_at, 'Pesanan', $event->actor?->name ?? 'Sistem', $event->order?->code,
                $event->title.($event->description ? ' — '.$event->description : '')]);
        }
        foreach ($activities->sortBy(fn (array $row) => $row[0]?->timestamp ?? 0) as $row) {
            yield [$this->dateText($row[0]), $row[1], $row[2], $row[3], $row[4]];
        }
    }

    private function safeCsvCell(mixed $cell): mixed
    {
        if (! is_string($cell)) {
            return $cell;
        }

        return preg_match('/^\s*[=+@-]/u', $cell) === 1 ? "'".$cell : $cell;
    }

    /** @param Collection<int, FoodOrder> $orders */
    private function deliveryMetrics(Collection $orders): array
    {
        $durations = $orders->filter(fn (FoodOrder $order): bool => $order->picked_up_at !== null && $order->delivered_at !== null)
            ->map(fn (FoodOrder $order): int => $order->picked_up_at->diffInMinutes($order->delivered_at));
        $etaOrders = $orders->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) !== null);
        $onTime = $etaOrders->filter(fn (FoodOrder $order): bool => $this->arrivedWithinEstimate($order) === true)->count();

        return [
            'average_minutes' => $durations->isEmpty() ? null : (int) round((float) $durations->average()),
            'on_time_rate' => $etaOrders->isEmpty() ? null : round($onTime / $etaOrders->count() * 100, 1),
        ];
    }

    private function arrivedWithinEstimate(FoodOrder $order): ?bool
    {
        if ($order->delivered_at === null) {
            return null;
        }

        $estimatedArrival = $this->trackingSnapshot->estimatedArrivalFor($order);
        if ($estimatedArrival === null) {
            return null;
        }

        return $order->delivered_at->lessThanOrEqualTo($estimatedArrival);
    }

    private function dateText(mixed $date): ?string
    {
        return $date?->timezone(config('app.timezone'))->format('Y-m-d H:i:s');
    }

    private function roleLabel(string $role): string
    {
        return match ($role) {
            'admin' => 'Admin',
            'restaurant_owner' => 'Pemilik resto',
            'courier' => 'Kurir',
            'customer' => 'Pelanggan',
            default => $role,
        };
    }
}
