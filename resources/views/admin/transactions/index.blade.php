@extends('layouts.app')

@section('title', 'Keuangan platform')
@section('breadcrumb', 'Keuangan')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">PUSAT KEUANGAN</p><h1>Pembayaran dan pencairan</h1><p>Riwayat pembayaran pelanggan serta permintaan pencairan resto dan kurir.</p></div>
</div>

<section class="panel admin-section">
    <form class="admin-filters finance-filters" method="GET" action="{{ route('admin.transactions.index') }}">
        <div class="table-search"><input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Referensi, pesanan, pelanggan, resto, atau kurir"><button type="submit">Cari</button></div>
        <select name="status" aria-label="Filter status keuangan">
            <option value="">Semua status</option>
            @foreach (['pending', 'paid', 'expired', 'cancelled', 'failed', 'refunded', 'processing', 'succeeded', 'reversed'] as $status)
                <option value="{{ $status }}" @selected($filters['status'] === $status)>{{ ucfirst($status) }}</option>
            @endforeach
        </select>
        <label class="finance-date-filter">Dari<input type="date" name="from" value="{{ $filters['from'] }}"></label>
        <label class="finance-date-filter">Sampai<input type="date" name="to" value="{{ $filters['to'] }}"></label>
        <button class="button button-outline button-small" type="submit">Terapkan</button>
        <a class="button button-outline button-small" href="{{ route('admin.transactions.index') }}">Bersihkan</a>
    </form>
</section>

<section class="panel admin-section">
    <div class="panel-heading"><div><h2>Pembayaran pelanggan</h2><p>{{ number_format($payments->total()) }} catatan pembayaran.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>REFERENSI</th><th>PESANAN / RESTORAN</th><th>METODE / PENYEDIA</th><th>JUMLAH</th><th>STATUS</th><th>WAKTU</th><th>TINDAKAN</th></tr></thead>
            <tbody>
                @forelse ($payments as $payment)
                    <tr>
                        <td><strong>{{ $payment->reference }}</strong></td>
                        <td>{{ $payment->order?->code ?? 'Pesanan dihapus' }}<span class="cell-subtitle">{{ $payment->order?->restaurant?->name }}</span></td>
                        <td>{{ strtoupper($payment->method) }}<span class="cell-subtitle">{{ $payment->provider }}</span></td>
                        <td>Rp{{ number_format((int) $payment->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payment->status }}">{{ ucfirst($payment->status) }}</span></td>
                        <td>{{ ($payment->paid_at ?? $payment->created_at)?->format('d M Y, H:i') }}</td>
                        <td>
                            @if (auth()->user()->hasAdminPermission('transactions.reconcile') && $payment->provider === 'xendit' && in_array($payment->status, ['pending', 'expired', 'failed'], true) && filled($payment->metadata['session_id'] ?? null))
                                <form method="POST" action="{{ route('admin.transactions.reconcile', $payment) }}" onsubmit="return confirm('Ambil status terbaru dari Xendit? GoPAM tidak akan menandai pembayaran lunas secara manual.')">@csrf<button class="button button-outline button-small" type="submit">Cek Xendit</button></form>
                            @else
                                <span class="muted-copy">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="table-empty">Belum ada pembayaran.</td></tr>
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
            <thead><tr><th>REFERENSI</th><th>RESTORAN</th><th>JUMLAH</th><th>STATUS</th><th>DIMINTA</th><th>CATATAN</th><th>TINDAK LANJUT</th></tr></thead>
            <tbody>
                @forelse ($restaurantPayouts as $payout)
                    <tr>
                        <td><strong>{{ $payout->reference_id }}</strong></td>
                        <td>{{ $payout->restaurant?->name ?? 'Restoran dihapus' }}</td>
                        <td>Rp{{ number_format((int) $payout->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payout->status }}">{{ ucfirst($payout->status) }}</span></td>
                        <td>{{ $payout->requested_at?->format('d M Y, H:i') }}</td>
                        <td>{{ $payout->failure_code ?? $payout->provider_status ?? '—' }}</td>
                        <td>
                            @if (auth()->user()->hasAdminPermission('transactions.reconcile'))
                                <details class="payout-follow-up"><summary>Catat</summary><form method="POST" action="{{ route('admin.transactions.restaurant-payout-follow-up', $payout) }}">@csrf<textarea name="note" rows="2" minlength="8" maxlength="160" placeholder="Catatan tindak lanjut" required></textarea><button class="button button-outline button-small" type="submit">Simpan catatan</button></form></details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="table-empty">Belum ada permintaan pencairan restoran.</td></tr>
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
            <thead><tr><th>REFERENSI</th><th>KURIR</th><th>JUMLAH</th><th>STATUS</th><th>DIMINTA</th><th>CATATAN</th><th>TINDAK LANJUT</th></tr></thead>
            <tbody>
                @forelse ($courierPayouts as $payout)
                    <tr>
                        <td><strong>{{ $payout->reference_id }}</strong></td>
                        <td>{{ $payout->courier?->name ?? 'Kurir dihapus' }}<span class="cell-subtitle">{{ $payout->courier?->user?->email }}</span></td>
                        <td>Rp{{ number_format((int) $payout->amount, 0, ',', '.') }}</td>
                        <td><span class="status-pill status-{{ $payout->status }}">{{ ucfirst($payout->status) }}</span></td>
                        <td>{{ $payout->requested_at?->format('d M Y, H:i') }}</td>
                        <td>{{ $payout->failure_code ?? $payout->provider_status ?? '—' }}</td>
                        <td>
                            @if (auth()->user()->hasAdminPermission('transactions.reconcile'))
                                <details class="payout-follow-up"><summary>Catat</summary><form method="POST" action="{{ route('admin.transactions.courier-payout-follow-up', $payout) }}">@csrf<textarea name="note" rows="2" minlength="8" maxlength="160" placeholder="Catatan tindak lanjut" required></textarea><button class="button button-outline button-small" type="submit">Simpan catatan</button></form></details>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="table-empty">Belum ada permintaan pencairan kurir.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $courierPayouts->links() }}</div>
</section>
@endsection
