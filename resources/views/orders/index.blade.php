@extends('layouts.app')

@section('title', 'Pesanan')
@section('breadcrumb', 'Pesanan')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">PESANAN MAKANAN</p>
        <h1>Setiap pesanan, jelas tahapnya.</h1>
        <p>Periksa detail, catatan pelanggan, dan waktu sebelum pesanan diteruskan.</p>
    </div>
    <div class="open-indicator"><i></i> {{ $restaurant->is_open ? 'Buka menerima pesanan' : 'Restoran tutup' }}</div>
</div>

<section class="panel order-workspace">
    <div class="panel-heading orders-toolbar">
        <div><h2>Daftar pesanan</h2><p>{{ $orders->total() }} pesanan tercatat</p></div>
        <form class="table-search" method="GET" action="{{ route('orders.index') }}">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari ID atau pelanggan">
            @if ($currentStatus !== '')<input type="hidden" name="status" value="{{ $currentStatus }}">@endif
            <button type="submit">Cari</button>
        </form>
    </div>
    <nav class="filter-tabs" aria-label="Filter status">
        <a class="{{ $currentStatus === '' ? 'selected' : '' }}" href="{{ route('orders.index', request()->except('status', 'page')) }}">Semua</a>
        @foreach (['confirmed' => 'Baru', 'preparing' => 'Disiapkan', 'ready_for_pickup' => 'Siap dijemput', 'picked_up' => 'Diantar'] as $key => $label)
            <a class="{{ $currentStatus === $key ? 'selected' : '' }}" href="{{ route('orders.index', array_merge(request()->except('page'), ['status' => $key])) }}">{{ $label }}</a>
        @endforeach
    </nav>
    <div class="table-scroll">
        <table>
            <thead><tr><th>ID PESANAN</th><th>PELANGGAN</th><th>MENU & CATATAN</th><th>TOTAL</th><th>STATUS</th><th>TINDAKAN</th></tr></thead>
            <tbody>
            @forelse ($orders as $order)
                <tr>
                    <td><strong class="order-code">#{{ $order->code }}</strong><small class="cell-subtitle">{{ $order->created_at->format('d M · H:i') }}</small></td>
                    <td><strong>{{ $order->customer_name }}</strong><small class="cell-subtitle">{{ $order->customer_phone }}</small></td>
                    <td>
                        @foreach ($order->items as $item)<span class="order-line">{{ $item->quantity }}× {{ $item->item_name }}</span>@endforeach
                        @if ($order->customer_note)<small class="cell-subtitle">Catatan: {{ $order->customer_note }}</small>@endif
                    </td>
                    <td>
                        <strong>Rp{{ number_format($order->grand_total, 0, ',', '.') }}</strong>
                        <small class="cell-subtitle">
                            @switch($order->payment_status)
                                @case('paid') Pembayaran berhasil @break
                                @case('expired') Sesi pembayaran kedaluwarsa @break
                                @case('cancelled') Pembayaran dibatalkan @break
                                @case('cash_on_delivery') Tunai saat tiba @break
                                @default {{ $order->payment_method === 'digital' ? 'Menunggu pembayaran digital' : 'Tunai saat tiba' }}
                            @endswitch
                        </small>
                    </td>
                    <td><span class="status-pill status-{{ $order->status }}">{{ str_replace('_', ' ', ucfirst($order->status)) }}</span></td>
                    <td>
                        @if ($order->status === 'confirmed' || $order->status === 'preparing')
                            <form method="POST" action="{{ route('orders.status', $order) }}">@csrf @method('PATCH')
                                <input type="hidden" name="status" value="{{ $order->status === 'confirmed' ? 'preparing' : 'ready_for_pickup' }}">
                                <button class="button button-small button-primary" type="submit">{{ $order->status === 'confirmed' ? 'Mulai masak' : 'Siap dijemput' }} <span aria-hidden="true">→</span></button>
                            </form>
                        @elseif ($order->status === 'ready_for_pickup')
                            <span class="muted-copy">Menunggu kurir</span>
                        @elseif ($order->status === 'picked_up')
                            <span class="muted-copy">{{ $order->courier?->name ?? 'Kurir menuju pelanggan' }}</span>
                        @else
                            <span class="muted-copy">—</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="table-empty">Belum ada pesanan yang cocok dengan filter ini.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $orders->links() }}</div>
</section>

<section class="info-strip"><span class="info-icon">✓</span><div><strong>Stok dijaga saat checkout</strong><p>Harga dan ketersediaan dikunci oleh server ketika pelanggan membuat pesanan.</p></div></section>
@endsection
