@extends('layouts.app')

@section('title', 'Laporan restoran')
@section('breadcrumb', 'Laporan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">LAPORAN RESTORAN</p><h1>Ringkasan {{ $restaurant->name }}.</h1><p>Unduh pesanan, penjualan menu, pembayaran, dan pencairan restoran Anda.</p></div>
</div>

<section class="panel report-toolbar">
    <form method="GET" action="{{ route('reports.index') }}" class="report-date-form">
        <label>Dari tanggal<input type="date" name="from" value="{{ $from }}" required></label>
        <label>Sampai tanggal<input type="date" name="to" value="{{ $to }}" required></label>
        <button class="button button-outline" type="submit">Terapkan periode</button>
        <a class="button button-primary" href="{{ route('reports.export', ['from' => $from, 'to' => $to]) }}">Unduh Excel (.xlsx) <span aria-hidden="true">↓</span></a>
    </form>
    <p>Rentang maksimal 366 hari. Data yang diekspor hanya berasal dari restoran Anda.</p>
</section>

<section class="report-metric-grid">
    <article class="metric-card"><span>Semua pesanan</span><strong>{{ number_format($summary['orders'], 0, ',', '.') }}</strong><small>Dibuat pada periode</small></article>
    <article class="metric-card"><span>Pesanan selesai</span><strong>{{ number_format($summary['delivered'], 0, ',', '.') }}</strong><small>Status delivered</small></article>
    <article class="metric-card"><span>Subtotal pesanan selesai</span><strong>Rp{{ number_format($summary['delivered_sales'], 0, ',', '.') }}</strong><small>Subtotal menu, tanpa ongkir</small></article>
    <article class="metric-card"><span>Pesanan dibatalkan</span><strong>{{ number_format($summary['cancelled'], 0, ',', '.') }}</strong><small>Status cancelled</small></article>
    <article class="metric-card"><span>Pencairan diproses</span><strong>Rp{{ number_format($summary['payout_processing'], 0, ',', '.') }}</strong><small>Permintaan pada periode</small></article>
    <article class="metric-card"><span>Pencairan berhasil</span><strong>Rp{{ number_format($summary['payout_succeeded'], 0, ',', '.') }}</strong><small>Permintaan pada periode</small></article>
</section>

<section class="panel admin-section report-sheets-panel">
    <div class="panel-heading"><div><h2>Isi file Excel restoran</h2><p>Sheet penjualan menggabungkan nama menu yang sama dan hanya menghitung pesanan selesai.</p></div><span class="date-chip">{{ $from }} — {{ $to }}</span></div>
    <div class="report-sheet-grid report-sheet-grid-owner">
        <article><strong>Ringkasan</strong><span>Jumlah pesanan, pesanan selesai, dan pencairan.</span></article>
        <article><strong>Ringkasan Harian</strong><span>Jumlah pesanan dan nilai penjualan selesai per tanggal.</span></article>
        <article><strong>Pesanan</strong><span>Status, pelanggan, metode pembayaran, dan rincian tagihan.</span></article>
        <article><strong>Penjualan Menu</strong><span>Jumlah terjual, jumlah pesanan, dan nilai penjualan per menu.</span></article>
        <article><strong>Pembayaran</strong><span>Referensi pembayaran yang terkait dengan pesanan restoran Anda.</span></article>
        <article><strong>Pencairan</strong><span>Jumlah, status, waktu, dan informasi kegagalan pencairan.</span></article>
    </div>
</section>
@endsection
