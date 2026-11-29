@extends('layouts.app')

@section('title', 'Kurir & pengiriman')
@section('breadcrumb', 'Kurir')

@section('content')
@php
    $isPickedUp = $activeOrder?->status === 'picked_up';
    $destinationPoint = data_get($trackingSnapshot, 'destination', []);
    $mapTargetLatitude = $isPickedUp ? data_get($destinationPoint, 'latitude') : $restaurant->latitude;
    $mapTargetLongitude = $isPickedUp ? data_get($destinationPoint, 'longitude') : $restaurant->longitude;
    $mapTargetAddress = $isPickedUp
        ? ($activeOrder?->delivery_address ?? 'Alamat pelanggan')
        : trim(implode(', ', array_filter([$restaurant->address, $restaurant->city])));
@endphp
<div class="page-heading">
    <div>
        <p class="eyebrow">KURIR & PENGIRIMAN</p>
        <h1>Dari dapur, sampai tujuan.</h1>
        <p>Pantau perjalanan pesanan dan mitra kurir dalam satu tampilan.</p>
    </div>
    <span class="success-chip">âœ“ Pembayaran tercatat</span>
</div>

@if ($activeOrder)
    <section class="delivery-layout">
        <div class="delivery-main">
            <article class="panel map-card">
    <div class="map-toolbar"><span>📍 {{ $restaurant->city }}</span><span class="small-chip">Peta pengantaran</span></div>
    <div
        id="delivery-live-map"
        class="delivery-live-map"
        role="img"
        aria-label="Peta perjalanan kurir"
        data-courier-latitude="{{ $activeOrder->courier?->latitude ?? '' }}"
        data-courier-longitude="{{ $activeOrder->courier?->longitude ?? '' }}"
        data-target-latitude="{{ $mapTargetLatitude ?? '' }}"
        data-target-longitude="{{ $mapTargetLongitude ?? '' }}"
        data-target-label="{{ $isPickedUp ? 'Alamat pelanggan' : 'Lokasi restoran' }}"
        data-target-address="{{ $mapTargetAddress }}"
    ></div>
    <p id="delivery-map-message" class="delivery-map-message" role="status">
        @if ($mapTargetLatitude === null || $mapTargetLongitude === null)
            Koordinat tujuan belum tersedia. Simpan titik GPS pelanggan saat checkout.
        @elseif (! $activeOrder->courier || $activeOrder->courier->latitude === null || $activeOrder->courier->longitude === null)
            Peta tujuan tersedia. Menunggu titik GPS kurir dari aplikasi kurir.
        @else
            Kurir menuju {{ $mapTargetAddress }}. Posisi diperbarui otomatis.
        @endif
    </p>
</article>

            <article class="panel delivery-order-summary">
                <div class="delivery-order-title"><div><p class="eyebrow">PESANAN AKTIF</p><h2>#{{ $activeOrder->code }}</h2></div><span class="status-pill status-{{ $activeOrder->status }}">{{ str_replace('_', ' ', ucfirst($activeOrder->status)) }}</span></div>
                <div class="summary-items">
                    @foreach ($activeOrder->items as $item)
                        <div><span>{{ $item->quantity }}Ã— {{ $item->item_name }}</span><strong>Rp{{ number_format($item->line_total, 0, ',', '.') }}</strong></div>
                    @endforeach
                </div>
                <p class="destination-line"><span>Tujuan</span><strong>{{ $activeOrder->delivery_address }}</strong></p>
            </article>
        </div>

        <aside class="panel delivery-detail">
            <div class="panel-heading"><div><h2>Pengiriman berlangsung</h2><p>#{{ $activeOrder->code }} menuju pelanggan</p></div></div>
            <div class="eta-card"><span>ESTIMASI TIBA</span><strong>{{ now()->addMinutes($activeOrder->eta_minute)->format('H:i') }} â€“ {{ now()->addMinutes($activeOrder->eta_latest)->format('H:i') }}</strong><small>Perkiraan {{ $activeOrder->eta_minute }}â€“{{ $activeOrder->eta_latest }} menit Â· dapat berubah</small></div>
            <div class="courier-card">
                <p class="eyebrow">MITRA KURIR</p>
                @if ($activeOrder->courier)
                    <strong>{{ $activeOrder->courier->name }}</strong>
                    <span>{{ $activeOrder->courier->vehicle }} Â· {{ $activeOrder->courier->plate_number }}</span>
                    <small>â˜… {{ number_format((float) $activeOrder->courier->rating, 1, ',', '.') }} Â· {{ number_format($activeOrder->courier->completed_deliveries, 0, ',', '.') }} pengantaran</small>
                @else
                    <strong>Kurir sedang dicari</strong>
                    <span>Pesanan siap dijemput mitra kurir.</span>
                @endif
            </div>
            <div class="timeline-block">
                <p class="eyebrow">PERJALANAN PESANAN</p>
                @foreach ($activeOrder->events as $event)
                    <div class="timeline-step">
                        <span class="timeline-marker">{{ $loop->last ? 'â€¢' : 'âœ“' }}</span>
                        <div><strong>{{ $event->title }}</strong><small>{{ $event->created_at->format('H:i') }} Â· {{ $event->description }}</small></div>
                    </div>
                @endforeach
            </div>
            <a class="button button-primary button-wide" href="{{ route('orders.index') }}">Lihat semua pesanan <span aria-hidden="true">â†’</span></a>
        </aside>
    </section>
@else
    <section class="empty-delivery panel">
        <div class="empty-delivery-icon">âŒ</div>
        <h2>Belum ada pengiriman aktif.</h2>
        <p>Pesanan yang siap dijemput atau sedang diantar akan tampil di sini.</p>
        <a class="button button-primary" href="{{ route('orders.index') }}">Lihat pesanan</a>
    </section>
@endif

<section class="panel delivery-history">
    <div class="panel-heading"><div><h2>Pengiriman terbaru</h2><p>Riwayat pesanan selesai dan dibatalkan</p></div></div>
    <div class="delivery-history-list">
        @forelse ($recentDeliveries as $delivery)
            <div><span class="history-check">{{ $delivery->status === 'delivered' ? 'âœ“' : 'Ã—' }}</span><strong>#{{ $delivery->code }}</strong><span>{{ $delivery->customer_name }}</span><span class="status-pill status-{{ $delivery->status }}">{{ str_replace('_', ' ', ucfirst($delivery->status)) }}</span><small>{{ $delivery->created_at->format('d M Â· H:i') }}</small></div>
        @empty
            <p class="empty-note">Belum ada riwayat pengiriman.</p>
        @endforelse
    </div>
</section>
@endsection
