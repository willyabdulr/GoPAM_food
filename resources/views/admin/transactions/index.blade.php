@extends('layouts.app')

@section('title', 'Keuangan platform')
@section('breadcrumb', 'Keuangan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">PUSAT KEUANGAN</p><h1>Pembayaran dan pencairan</h1><p>Riwayat pembayaran pelanggan serta permintaan pencairan resto dan kurir.</p></div>
</div>

<section class="panel admin-section">
    <div class="panel-heading"><div><h2>Pembayaran pelanggan</h2><p>{{ number_format($payments->total()) }} catatan pembayaran.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>REFERENSI</th><th>PESANAN / RESTORAN</th><th>METODE / PENYEDIA</th><th>JUMLAH</th><th>STATUS</th><th>WAKTU</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td><strong>{{ $payment->reference }}</strong></td>
                        <td>{{ $payment->order?->code ?? 'Pesanan dihapus' }}<span class="cell-subtitle">{{ $payment->order?->restaurant?->name }}</span></td>
                        <td>{{ strtoupper($payment->method) }}<span class="cell-subtitle">{{ $payment->provider }}</span></td>
                        <td>Rp{{ number_format((int) $payment->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payment->status }}">{{ ucfirst($payment->status) }}</span></td>
                        <td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, H:i') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="table-empty">Belum ada pembayaran.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $payments->links() }}</div>
</section>

<section class="panel admin-section">
    <div class="panel-heading"><div><h2>Pencairan restoran</h2><p>{{ number_format($restaurantPayouts->total()) }} permintaan.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>REFERENSI</th><th>RESTORAN</th><th>JUMLAH</th><th>STATUS</th><th>DIMINTA</th><th>CATATAN</th></tr></thead>
            <tbody>
                @forelse ($restaurantPayouts as $payout)
                    <tr>
                        <td><strong>{{ $payout->reference_id }}</strong></td>
                        <td>{{ $payout->restaurant?->name ?? 'Restoran dihapus' }}</td>
                        <td>Rp{{ number_format((int) $payout->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payout->status }}">{{ ucfirst($payout->status) }}</span></td>
                        <td>{{ $payout->requested_at?->format('d M Y, H:i') }}</td>
                        <td>{{ $payout->failure_code ?? $payout->provider_status ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="table-empty">Belum ada permintaan pencairan restoran.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $restaurantPayouts->links() }}</div>
</section>

<section class="panel admin-section">
    <div class="panel-heading"><div><h2>Pencairan kurir</h2><p>{{ number_format($courierPayouts->total()) }} permintaan.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>REFERENSI</th><th>KURIR</th><th>JUMLAH</th><th>STATUS</th><th>DIMINTA</th><th>CATATAN</th></tr></thead>
            <tbody>
                @forelse ($courierPayouts as $payout)
                    <tr>
                        <td><strong>{{ $payout->reference_id }}</strong></td>
                        <td>{{ $payout->courier?->name ?? 'Kurir dihapus' }}<span class="cell-subtitle">{{ $payout->courier?->user?->email }}</span></td>
                        <td>Rp{{ number_format((int) $payout->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payout->status }}">{{ ucfirst($payout->status) }}</span></td>
                        <td>{{ $payout->requested_at?->format('d M Y, H:i') }}</td>
                        <td>{{ $payout->failure_code ?? $payout->provider_status ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="table-empty">Belum ada permintaan pencairan kurir.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $courierPayouts->links() }}</div>
</section>
@endsection
