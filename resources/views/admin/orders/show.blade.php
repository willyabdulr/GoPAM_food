@extends('layouts.app')

@section('title', 'Detail pesanan '.$order->code)
@section('breadcrumb', 'Detail pesanan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">PENANGANAN PESANAN</p><h1>#{{ $order->code }}</h1><p>Dibuat {{ $order->created_at?->format('d M Y, H:i') }} · <span class="status-pill status-{{ $order->status }}">{{ str_replace('_', ' ', $order->status) }}</span></p></div>
    <a class="button button-outline" href="{{ route('admin.orders.index') }}">Kembali ke pesanan</a>
</div>

<div class="order-admin-grid">
    <section class="panel admin-section">
        <div class="panel-heading"><div><h2>Rincian biaya</h2><p>Informasi pembayaran yang tercatat di GoPAM.</p></div></div>
        <div class="order-admin-lines">
            @foreach ($order->items as $item)
                <div><span>{{ $item->quantity }} × {{ $item->item_name }}</span><strong>Rp{{ number_format((int) $item->line_total, 0, ',', '.') }}</strong></div>
            @endforeach
            <div><span>Subtotal menu</span><strong>Rp{{ number_format((int) $order->item_subtotal, 0, ',', '.') }}</strong></div>
            <div><span>Ongkir</span><strong>Rp{{ number_format((int) $order->delivery_fee, 0, ',', '.') }}</strong></div>
            <div><span>Biaya layanan</span><strong>Rp{{ number_format((int) $order->service_fee, 0, ',', '.') }}</strong></div>
            <div><span>Diskon</span><strong>−Rp{{ number_format((int) $order->discount_amount, 0, ',', '.') }}</strong></div>
            <div class="order-admin-total"><span>Total</span><strong>Rp{{ number_format((int) $order->grand_total, 0, ',', '.') }}</strong></div>
        </div>
        @if ($order->customer_note)<p class="order-admin-note"><strong>Catatan pelanggan:</strong> {{ $order->customer_note }}</p>@endif
    </section>

    <section class="panel admin-section">
        <div class="panel-heading"><div><h2>Pihak terkait</h2><p>Data pelanggan, restoran, dan kurir pesanan.</p></div></div>
        <dl class="order-admin-details">
            <div><dt>Pelanggan</dt><dd>{{ $order->customer_name }} · {{ $order->customer_phone }}<small>{{ $order->customer?->email }}</small></dd></div>
            <div><dt>Alamat antar</dt><dd>{{ $order->delivery_address }}</dd></div>
            <div><dt>Restoran</dt><dd>{{ $order->restaurant?->name ?? 'Restoran dihapus' }}<small>{{ $order->restaurant?->owner?->name }}</small></dd></div>
            <div><dt>Kurir</dt><dd>{{ $order->courier?->name ?? 'Belum ditetapkan' }}<small>{{ $order->courier?->phone }}</small></dd></div>
            <div><dt>Pembayaran</dt><dd>{{ strtoupper($order->payment_method) }} · {{ strtoupper($order->payment_status) }}<small>{{ $order->payment?->provider }} · {{ $order->payment?->reference }}</small></dd></div>
            @if ($order->payment?->status === 'refunded')
                <div><dt>Refund</dt><dd>{{ $order->payment->refund_reference }}<small>{{ $order->payment->refunded_at?->format('d M Y, H:i') }}</small></dd></div>
            @endif
            <div><dt>Pengantaran</dt><dd>{{ $order->picked_up_at?->format('d M Y, H:i') ?? 'Belum dijemput' }}<small>{{ $order->delivered_at?->format('d M Y, H:i') ?? 'Belum sampai' }}</small></dd></div>
        </dl>
    </section>
</div>

<section class="panel admin-section">
    <div class="panel-heading"><div><h2>Riwayat status</h2><p>Jejak otomatis dan perubahan oleh admin.</p></div></div>
    <div class="admin-activity-list admin-activity-list-large">
        @forelse ($order->events as $event)
            <article class="admin-activity-row"><span class="activity-dot"></span><div><strong>{{ $event->title }}</strong><small>{{ $event->actor?->name ?? 'Sistem' }} · {{ $event->description ?? str_replace('_', ' ', $event->status) }}</small></div><time class="activity-time">{{ $event->created_at?->format('d M Y, H:i') }}</time></article>
        @empty
            <p class="table-empty">Belum ada catatan perjalanan untuk pesanan ini.</p>
        @endforelse
    </div>
</section>

@if (auth()->user()->hasAdminPermission('orders.manage'))
    <div class="order-admin-actions">
        @if ($order->status === 'ready_for_pickup')
            <section class="panel admin-section">
                <div class="panel-heading"><div><h2>{{ $order->courier_id ? 'Tetapkan ulang kurir' : 'Tetapkan kurir' }}</h2><p>Kurir hanya dapat membawa pesanan untuk pelanggan, alamat, dan restoran yang sama.</p></div></div>
                <form method="POST" action="{{ route('admin.orders.courier', $order) }}" class="security-form">
                    @csrf @method('PATCH')
                    <label class="profile-field">Kurir aktif<select name="courier_id" required><option value="">Pilih kurir</option>@foreach ($couriers as $courier)<option value="{{ $courier->id }}" @selected($order->courier_id === $courier->id)>{{ $courier->name }} · {{ $courier->vehicle }} · {{ $courier->is_available ? 'Tersedia' : 'Sedang bertugas' }}</option>@endforeach</select></label>
                    <label class="profile-field">Alasan penugasan<input name="reason" minlength="8" maxlength="500" required></label>
                    <button class="button button-primary" type="submit">Simpan penugasan</button>
                </form>
            </section>
        @endif

        @if (in_array($order->status, ['awaiting_payment', 'confirmed', 'preparing', 'ready_for_pickup'], true))
            <section class="panel admin-section">
                <div class="panel-heading"><div><h2>Batalkan pesanan</h2><p>Pesanan yang sudah dijemput tidak dapat dibatalkan dari sini.</p></div></div>
                <form method="POST" action="{{ route('admin.orders.cancel', $order) }}" class="security-form" onsubmit="return confirm('Batalkan pesanan ini? Tindakan akan tercatat di riwayat.')">
                    @csrf @method('PATCH')
                    <label class="profile-field">Alasan pembatalan<textarea name="reason" rows="3" minlength="8" maxlength="500" required></textarea></label>
                    @if ($order->payment?->status === 'paid')
                        <div class="info-strip"><span class="info-icon">!</span><div><strong>Refund penuh harus dilakukan lebih dulu di Xendit.</strong><p>Panel ini tidak mengirim refund. Lanjutkan setelah status refund berhasil dikonfirmasi di dashboard Xendit.</p></div></div>
                        <label class="profile-field">Referensi refund Xendit<input name="refund_reference" maxlength="120" required></label>
                        <label class="admin-checkbox"><input type="checkbox" name="refund_confirmed" value="1" required> Saya sudah memverifikasi refund penuh berhasil di Xendit</label>
                    @endif
                    <button class="button button-danger" type="submit">Batalkan pesanan</button>
                </form>
            </section>
        @endif
    </div>
@endif
@endsection
