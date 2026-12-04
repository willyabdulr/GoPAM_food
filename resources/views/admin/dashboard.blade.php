@extends('layouts.app')

@section('title', 'Pusat admin')
@section('breadcrumb', 'Ringkasan')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">PUSAT KENDALI GOPAM</p>
        <h1>Ringkasan platform</h1>
        <p>Pantau akun, pesanan, pembayaran, dan pencairan di seluruh GoPAM.</p>
    </div>
    <div class="admin-heading-actions">
        <a class="button button-outline" href="{{ route('admin.activity.index') }}">Lihat aktivitas</a>
        <a class="button button-primary" href="{{ route('admin.accounts.create') }}">+ Buat akun</a>
    </div>
</div>

<section class="metric-grid admin-metrics" aria-label="Ringkasan platform">
    <article class="metric-card"><span>Seluruh akun</span><strong>{{ number_format($summary['accounts']) }}</strong><small class="metric-neutral">{{ number_format($summary['activeAccounts']) }} akun aktif</small></article>
    <article class="metric-card"><span>Restoran</span><strong>{{ number_format($summary['restaurants']) }}</strong><small class="metric-neutral">Termasuk akun pemilik resto</small></article>
    <article class="metric-card"><span>Kurir</span><strong>{{ number_format($summary['couriers']) }}</strong><small class="metric-neutral">Profil operasional terdaftar</small></article>
    <article class="metric-card"><span>Pesanan hari ini</span><strong>{{ number_format($summary['ordersToday']) }}</strong><small class="metric-positive">{{ number_format($summary['activeOrders']) }} pesanan aktif</small></article>
</section>

<section class="metric-grid admin-metrics">
    <article class="metric-card"><span>Total pembayaran berhasil</span><strong>Rp{{ number_format($summary['paidTotal'], 0, ',', '.') }}</strong><small class="metric-positive">Dari seluruh transaksi sukses</small></article>
    <article class="metric-card"><span>Pencairan diproses</span><strong>{{ number_format($summary['pendingPayouts']) }}</strong><small class="metric-neutral">Permintaan resto dan kurir</small></article>
    <a class="metric-card admin-shortcut" href="{{ route('admin.accounts.index', ['role' => 'restaurant_owner']) }}"><span>Akun pemilik restoran</span><strong>Kelola</strong><small class="metric-positive">Cari, perbaiki, atau nonaktifkan</small></a>
    <a class="metric-card admin-shortcut" href="{{ route('admin.transactions.index') }}"><span>Keuangan platform</span><strong>Buka</strong><small class="metric-positive">Pembayaran dan pencairan</small></a>
</section>

<section class="admin-daily-chart-grid" aria-label="Grafik harian platform">
    <article class="panel admin-daily-chart">
        <div class="panel-heading"><div><h2>Pesanan harian</h2><p>Pesanan dibuat dan dibatalkan · 7 hari</p></div></div>
        @php($maxOrders = max((int) $dailyMetrics->max('orders'), 1))
        <div class="chart">
            <div class="chart-axis"><span>{{ number_format($maxOrders) }}</span><span>0</span></div>
            <div class="chart-bars">
                @foreach ($dailyMetrics as $day)
                    <div class="chart-column">
                        <div class="chart-bar {{ $day['cancelled'] > 0 ? 'chart-bar-loss' : '' }}" style="height: {{ max(5, (int) round($day['orders'] / $maxOrders * 100)) }}%" title="{{ $day['orders'] }} pesanan · {{ $day['cancelled'] }} dibatalkan"></div>
                        <span>{{ $day['label'] }}</span>
                        <small class="admin-chart-detail">{{ $day['orders'] }} / {{ $day['cancelled'] }} batal</small>
                    </div>
                @endforeach
            </div>
        </div>
    </article>
    <article class="panel admin-daily-chart">
        <div class="panel-heading"><div><h2>Pembayaran terverifikasi</h2><p>Transaksi digital aktual · 7 hari</p></div></div>
        @php($maxPayments = max((int) $dailyMetrics->max('payments'), 1))
        <div class="chart">
            <div class="chart-axis"><span>Rp{{ number_format($maxPayments, 0, ',', '.') }}</span><span>Rp0</span></div>
            <div class="chart-bars">
                @foreach ($dailyMetrics as $day)
                    <div class="chart-column">
                        <div class="chart-bar chart-bar-current" style="height: {{ max(5, (int) round($day['payments'] / $maxPayments * 100)) }}%" title="Rp{{ number_format($day['payments'], 0, ',', '.') }}"></div>
                        <span>{{ $day['label'] }}</span>
                        <small class="admin-chart-detail">Rp{{ number_format($day['payments'], 0, ',', '.') }}</small>
                    </div>
                @endforeach
            </div>
        </div>
    </article>
    <article class="panel admin-daily-chart">
        <div class="panel-heading"><div><h2>Waktu pengantaran</h2><p>Penjemputan sampai diterima · 7 hari</p></div></div>
        @php($maxDeliveryMinutes = max((int) $dailyMetrics->max('average_delivery_minutes'), 1))
        <div class="chart">
            <div class="chart-axis"><span>{{ $maxDeliveryMinutes }} mnt</span><span>0 mnt</span></div>
            <div class="chart-bars">
                @foreach ($dailyMetrics as $day)
                    <div class="chart-column">
                        <div class="chart-bar {{ ($day['average_delivery_minutes'] ?? 0) > 30 ? 'chart-bar-loss' : '' }}" style="height: {{ max(5, (int) round(($day['average_delivery_minutes'] ?? 0) / $maxDeliveryMinutes * 100)) }}%" title="{{ $day['average_delivery_minutes'] === null ? 'Belum ada data' : $day['average_delivery_minutes'].' menit' }}"></div>
                        <span>{{ $day['label'] }}</span>
                        <small class="admin-chart-detail">{{ $day['average_delivery_minutes'] === null ? '—' : $day['average_delivery_minutes'].' mnt' }} · {{ $day['delivered'] }} order</small>
                    </div>
                @endforeach
            </div>
        </div>
    </article>
</section>

<section class="panel admin-section">
    <div class="panel-heading">
        <div><h2>Pesanan terbaru</h2><p>Aktivitas pesanan dari semua restoran.</p></div>
        <a class="text-link" href="{{ route('admin.orders.index') }}">Semua pesanan →</a>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>KODE / WAKTU</th><th>PELANGGAN</th><th>RESTORAN</th><th>TOTAL</th><th>STATUS</th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><strong class="order-code">{{ $order->code }}</strong><span class="cell-subtitle">{{ $order->created_at?->format('d M Y, H:i') }}</span></td>
                        <td>{{ $order->customer_name }}<span class="cell-subtitle">{{ $order->customer?->email ?? $order->customer_phone }}</span></td>
                        <td>{{ $order->restaurant?->name ?? 'Restoran dihapus' }}<span class="cell-subtitle">Kurir: {{ $order->courier?->name ?? 'Belum ditugaskan' }}</span></td>
                        <td>Rp{{ number_format((int) $order->grand_total, 0, ',', '.') }}<span class="cell-subtitle">{{ strtoupper($order->payment_status) }}</span></td>
                        <td><span class="status-pill status-{{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="table-empty">Belum ada pesanan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel admin-section">
    <div class="panel-heading">
        <div><h2>Perubahan akun terakhir</h2><p>Catatan tindakan dari panel administrasi.</p></div>
        <a class="text-link" href="{{ route('admin.activity.index') }}">Semua aktivitas →</a>
    </div>
    <div class="admin-activity-list">
        @forelse ($activities as $activity)
            <article class="admin-activity-row">
                <span class="activity-dot"></span>
                <div><strong>{{ $activity->description }}</strong><small>{{ $activity->actor?->name ?? 'Administrator dihapus' }} · {{ $activity->created_at?->diffForHumans() }}</small></div>
                <span class="activity-kind">{{ str_replace('.', ' · ', $activity->action) }}</span>
            </article>
        @empty
            <p class="table-empty">Belum ada catatan administrasi.</p>
        @endforelse
    </div>
</section>
@endsection
