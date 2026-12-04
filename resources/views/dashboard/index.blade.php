@extends('layouts.app')

@section('title', 'Dashboard')
@section('breadcrumb', 'Dashboard')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">OVERVIEW BISNIS</p>
        <h1>Selamat siang, tim {{ $restaurant->name }}</h1>
        <p>Pantau performa, pesanan, dan pengiriman dalam satu tempat.</p>
    </div>
    <div class="date-chip">{{ now()->locale('id')->translatedFormat('d F Y') }} <span>⌄</span></div>
</div>

<section class="business-banner">
    <div>
        <h2>Bisnis lancar, pelanggan senang.</h2>
        <p>{{ $activeOrders }} pesanan sedang diproses. Pastikan setiap hidangan tiba tepat waktu.</p>
    </div>
    <a class="button button-light" href="{{ route('orders.index') }}">Kelola pesanan <span aria-hidden="true">→</span></a>
</section>

<section class="metric-grid" aria-label="Ringkasan bisnis">
    <article class="metric-card">
        <span>Pendapatan hari ini</span>
        <strong>Rp{{ number_format($todayRevenue, 0, ',', '.') }}</strong>
        <small class="metric-positive">↗ Ringkasan transaksi terbayar</small>
    </article>
    <article class="metric-card">
        <span>Total pesanan</span>
        <strong>{{ $todayOrders }} pesanan</strong>
        <small class="metric-neutral">{{ $activeOrders }} masih diproses hari ini</small>
    </article>
    <article class="metric-card">
        <span>Rata-rata pengiriman</span>
        <strong>24 menit</strong>
        <small class="metric-positive">↓ ETA dihitung sebelum checkout</small>
    </article>
    <article class="metric-card">
        <span>Kepuasan pelanggan</span>
        <strong>{{ number_format((float) $restaurant->rating, 1, ',', '.') }} / 5</strong>
        <small class="metric-positive">★ Rating restoran</small>
    </article>
</section>

<section class="info-strip">
    <span class="info-icon">Rp</span>
    <div>
        <strong>Total dana yang sudah diterima: Rp{{ number_format($totalReceived, 0, ',', '.') }}</strong>
        <p>Saldo digital yang bisa dicairkan: Rp{{ number_format($availableBalance, 0, ',', '.') }}. Penerimaan COD yang sudah dibayar ke restoran tercatat sebagai tunai.</p>
    </div>
    <a class="text-link-static" href="{{ route('transactions.index') }}">Kelola saldo dan pencairan â†’</a>
</section>

<section class="dashboard-panels">
    <article class="panel revenue-panel">
        <div class="panel-heading">
            <div><h2>Tren pendapatan</h2><p>Performa penjualan 7 hari terakhir</p></div>
            <span class="small-chip">7 hari terakhir</span>
        </div>
        @php($maxRevenue = max((int) $dailyRevenue->max('value'), 1))
        <div class="chart">
            <div class="chart-axis"><span>Rp{{ number_format($maxRevenue, 0, ',', '.') }}</span><span>Rp0</span></div>
            <div class="chart-bars">
                @foreach ($dailyRevenue as $day)
                    <div class="chart-column">
                        <div class="chart-bar {{ $loop->last ? 'chart-bar-current' : '' }}" style="height: {{ max(8, (int) round($day['value'] / $maxRevenue * 100)) }}%" title="Rp{{ number_format($day['value'], 0, ',', '.') }}"></div>
                        <span>{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </article>

    <article class="panel popular-panel">
        <div class="panel-heading">
            <div><h2>Menu paling disukai</h2><p>Berdasarkan pesanan 7 hari terakhir</p></div>
        </div>
        @php($maxSold = max((int) $popularItems->max('units_sold'), 1))
        <div class="popular-list">
            @forelse ($popularItems as $item)
                <div class="popular-row">
                    <span class="popular-rank">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                    <div class="popular-detail"><div><strong>{{ $item->name }}</strong><small>{{ (int) ($item->units_sold ?? 0) }} terjual</small></div>
                        <div class="popular-track"><i style="width: {{ max(5, (int) round(($item->units_sold ?? 0) / $maxSold * 100)) }}%"></i></div>
                    </div>
                </div>
            @empty
                <p class="empty-note">Menu akan tampil di sini setelah ada pesanan.</p>
            @endforelse
        </div>
    </article>

    <article class="panel revenue-panel">
        <div class="panel-heading">
            <div><h2>Grafik laba / rugi harian</h2><p>Penerimaan bersih setelah promo dikurangi biaya yang dicatat.</p></div>
            <span class="small-chip">7 hari terakhir</span>
        </div>
        @php($maxNet = max((int) $dailyProfitLoss->max(fn ($day) => abs($day['net'])), 1))
        <div class="chart">
            <div class="chart-axis"><span>Rp{{ number_format($maxNet, 0, ',', '.') }}</span><span>Rp0</span></div>
            <div class="chart-bars">
                @foreach ($dailyProfitLoss as $day)
                    <div class="chart-column">
                        <div class="chart-bar {{ $day['net'] < 0 ? 'chart-bar-loss' : '' }}" style="height: {{ max(8, (int) round(abs($day['net']) / $maxNet * 100)) }}%" title="{{ $day['net'] < 0 ? 'Rugi' : 'Laba' }} Rp{{ number_format(abs($day['net']), 0, ',', '.') }}&#10;Penerimaan Rp{{ number_format($day['income'], 0, ',', '.') }}&#10;Biaya Rp{{ number_format($day['expenses'], 0, ',', '.') }}"></div>
                        <span>{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
        <p class="finance-chart-note">Angka ini estimasi operasional dari pesanan yang diterima setelah diskon dikurangi biaya yang dicatat pada aplikasi. Catat seluruh biaya agar hasilnya lengkap.</p>
    </article>
</section>

<section class="panel recent-panel">
    <div class="panel-heading">
        <div><h2>Pesanan terbaru</h2><p>Informasi pesanan dan status terkini</p></div>
        <a class="text-link" href="{{ route('orders.index') }}">Lihat semua pesanan <span aria-hidden="true">→</span></a>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>ID PESANAN</th><th>PELANGGAN</th><th>MENU</th><th>TOTAL</th><th>STATUS</th><th>WAKTU</th></tr></thead>
            <tbody>
            @forelse ($recentOrders as $order)
                <tr>
                    <td><strong class="order-code">#{{ $order->code }}</strong></td>
                    <td>{{ $order->customer_name }}</td>
                    <td>{{ $order->items->sum('quantity') }}× {{ $order->items->first()?->item_name ?? 'Menu' }}</td>
                    <td>Rp{{ number_format($order->grand_total, 0, ',', '.') }}</td>
                    <td><span class="status-pill status-{{ $order->status }}">{{ str_replace('_', ' ', ucfirst($order->status)) }}</span></td>
                    <td>{{ $order->created_at->format('H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="table-empty">Belum ada pesanan masuk.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
