@extends('layouts.app')

@section('title', 'Laporan platform')
@section('breadcrumb', 'Laporan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">LAPORAN PLATFORM</p><h1>Data operasional dalam satu workbook.</h1><p>Tren pesanan, pembayaran, pembatalan, waktu pengantaran, performa restoran, dan kurir.</p></div>
</div>

<section class="panel report-toolbar">
    <form method="GET" action="{{ route('admin.reports.index') }}" class="report-date-form">
        <label>Dari tanggal<input type="date" name="from" value="{{ $from }}" required></label>
        <label>Sampai tanggal<input type="date" name="to" value="{{ $to }}" required></label>
        <button class="button button-outline" type="submit">Terapkan periode</button>
        <a class="button button-primary" href="{{ route('admin.reports.export', ['from' => $from, 'to' => $to]) }}">Unduh Excel (.xlsx) <span aria-hidden="true">↓</span></a>
    </form>
    <p>Rentang maksimal 366 hari. Tanggal mengikuti zona waktu aplikasi. CSV memakai titik koma dan UTF-8 agar mudah dibuka di Excel.</p>
</section>

<section class="report-metric-grid">
    <article class="metric-card"><span>Semua pesanan</span><strong>{{ number_format($summary['orders'], 0, ',', '.') }}</strong><small>Pesanan dibuat pada periode</small></article>
    <article class="metric-card"><span>Nilai pesanan non-batal</span><strong>Rp{{ number_format($summary['order_value'], 0, ',', '.') }}</strong><small>Tidak termasuk pesanan dibatalkan</small></article>
    <article class="metric-card"><span>Pembayaran digital terverifikasi</span><strong>Rp{{ number_format($summary['paid_total'], 0, ',', '.') }}</strong><small>Pembayaran demo tidak dihitung</small></article>
    <article class="metric-card"><span>Pesanan selesai</span><strong>{{ number_format($summary['delivered'], 0, ',', '.') }}</strong><small>Status delivered</small></article>
    <article class="metric-card"><span>Pesanan dibatalkan</span><strong>{{ number_format($summary['cancelled'], 0, ',', '.') }}</strong><small>Status cancelled</small></article>
    <article class="metric-card"><span>Pencairan diproses</span><strong>{{ number_format($summary['processing_payouts'], 0, ',', '.') }}</strong><small>Resto dan kurir</small></article>
    <article class="metric-card"><span>Akun baru</span><strong>{{ number_format($summary['new_accounts'], 0, ',', '.') }}</strong><small>Dibuat pada periode</small></article>
    <article class="metric-card"><span>Rata-rata waktu antar</span><strong>{{ $summary['average_delivery_minutes'] === null ? '—' : number_format($summary['average_delivery_minutes'], 0, ',', '.').' mnt' }}</strong><small>Dari kurir mengambil hingga mengantar</small></article>
    <article class="metric-card"><span>Tiba sesuai ETA</span><strong>{{ $summary['on_time_rate'] === null ? '—' : number_format($summary['on_time_rate'], 1, ',', '.').'%' }}</strong><small>Dibanding estimasi pelacakan aplikasi</small></article>
</section>

<section class="panel admin-section report-sheets-panel">
    <div class="panel-heading"><div><h2>Isi file Excel admin</h2><p>Setiap bagian tersedia pada sheet terpisah dan dapat difilter di Excel.</p></div><span class="date-chip">{{ $from }} — {{ $to }}</span></div>
    <div class="report-sheet-grid">
        <article><strong>Ringkasan</strong><span>Angka utama dan periode laporan.</span></article>
        <article><strong>Ringkasan Harian</strong><span>Tren pesanan dan pembayaran digital per tanggal.</span></article>
        <article><strong>Performa Restoran</strong><span>Pesanan selesai/batal, nilai menu, dan waktu pengantaran.</span></article>
        <article><strong>Performa Kurir</strong><span>Jumlah pengantaran, pendapatan, durasi, serta ketepatan ETA.</span></article>
        <article><strong>Pesanan</strong><span>Status, restoran, pelanggan, kurir, serta rincian nilai.</span></article>
        <article><strong>Pembayaran</strong><span>Metode, penyedia, status, referensi, dan jumlah.</span></article>
        <article><strong>Pencairan Resto</strong><span>Permintaan pencairan dan status penyedia.</span></article>
        <article><strong>Pencairan Kurir</strong><span>Permintaan pencairan kurir dan hasilnya.</span></article>
        <article><strong>Akun Baru</strong><span>Identitas dan profil operasional akun yang dibuat pada periode.</span></article>
        <article><strong>Aktivitas</strong><span>Perubahan administrasi dan jejak perjalanan pesanan.</span></article>
    </div>
    <p class="report-privacy-note">File admin berisi data operasional platform. Simpan dan bagikan hanya kepada pihak yang berwenang.</p>
</section>

<section class="panel admin-section report-csv-panel">
    <div class="panel-heading"><div><h2>Ekspor CSV per laporan</h2><p>CSV mengikuti periode di atas dan dapat dipakai sebagai data mentah untuk pengolahan lebih lanjut.</p></div></div>
    <div class="report-csv-actions">
        @foreach (['orders' => 'Pesanan', 'payments' => 'Pembayaran', 'restaurants' => 'Performa restoran', 'couriers' => 'Performa kurir', 'activity' => 'Aktivitas'] as $dataset => $label)
            <a class="button button-outline" href="{{ route('admin.reports.csv', ['dataset' => $dataset, 'from' => $from, 'to' => $to]) }}">Unduh {{ $label }} CSV</a>
        @endforeach
    </div>
</section>
@endsection
