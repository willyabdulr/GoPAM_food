@extends('layouts.app')

@section('title', 'Semua pesanan')
@section('breadcrumb', 'Semua pesanan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">OPERASIONAL PLATFORM</p><h1>Semua pesanan</h1><p>Pantau status, pembayaran, pelanggan, restoran, dan kurir.</p></div>
</div>

<section class="panel admin-section">
    <form class="admin-filters" method="GET" action="{{ route('admin.orders.index') }}">
        <div class="table-search"><input type="search" name="q" value="{{ request('q') }}" placeholder="Kode pesanan, pelanggan, restoran"><button type="submit">Cari</button></div>
        <select name="status" aria-label="Filter status pesanan">
            <option value="">Semua status</option>
            @foreach ($statuses as $status)
                <option value="{{ $status }}" @selected($currentStatus === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
            @endforeach
        </select>
        <button class="button button-outline button-small" type="submit">Terapkan</button>
    </form>
    <div class="panel-heading admin-list-heading"><div><h2>Pesanan platform</h2><p>{{ number_format($orders->total()) }} pesanan ditemukan.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>PESANAN</th><th>PELANGGAN</th><th>RESTORAN / PEMILIK</th><th>KURIR</th><th>PEMBAYARAN</th><th>STATUS</th><th>DETAIL</th></tr></thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr>
                        <td><strong class="order-code">{{ $order->code }}</strong><span class="cell-subtitle">{{ $order->created_at?->format('d M Y, H:i') }}</span><span class="cell-subtitle">{{ $order->items->count() }} jenis menu</span></td>
                        <td><strong>{{ $order->customer_name }}</strong><span class="cell-subtitle">{{ $order->customer?->email ?? $order->customer_phone }}</span></td>
                        <td>{{ $order->restaurant?->name ?? 'Restoran dihapus' }}<span class="cell-subtitle">{{ $order->restaurant?->owner?->name ?? 'Pemilik tidak tersedia' }}</span></td>
                        <td>{{ $order->courier?->name ?? 'Belum ditugaskan' }}<span class="cell-subtitle">{{ $order->courier?->user?->phone }}</span></td>
                        <td><strong>Rp{{ number_format((int) $order->grand_total, 0, ',', '.') }}</strong><span class="cell-subtitle">{{ strtoupper($order->payment_method) }} · {{ strtoupper($order->payment_status) }}</span></td>
                        <td><span class="status-pill status-{{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span></td>
                        <td><a class="button button-outline button-small" href="{{ route('admin.orders.show', $order) }}">Buka detail</a></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="table-empty">Belum ada pesanan.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $orders->links() }}</div>
</section>
@endsection
