@extends('layouts.app')

@section('title', 'Transaksi')
@section('breadcrumb', 'Transaksi')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">TRANSAKSI & SALDO</p>
        <h1>Pendapatan restoran dan pencairan.</h1>
        <p>Pantau uang yang sudah diterima dan ajukan pencairan saldo digital.</p>
    </div>
    <span class="transaction-note">COD tunai dipisahkan dari saldo digital</span>
</div>

@php($summary = $wallet['summary'])
<section class="transaction-metrics">
    <article class="metric-card"><span>Total dana diterima</span><strong>Rp{{ number_format($summary['total_received'], 0, ',', '.') }}</strong><small class="metric-positive">Subtotal pesanan yang sudah diterima restoran</small></article>
    <article class="metric-card"><span>Saldo digital tersedia</span><strong>Rp{{ number_format($summary['available_balance'], 0, ',', '.') }}</strong><small class="metric-positive">Saldo yang dapat dicairkan</small></article>
    <article class="metric-card"><span>COD diterima tunai</span><strong>Rp{{ number_format($summary['cash_received_total'], 0, ',', '.') }}</strong><small class="metric-neutral">Sudah dibayar kurir ke restoran</small></article>
    <article class="metric-card"><span>Pembayaran digital nyata</span><strong>Rp{{ number_format($summary['digital_received_total'], 0, ',', '.') }}</strong><small class="metric-neutral">Pembayaran simulasi tidak dihitung</small></article>
</section>

<section class="wallet-panels">
    <article class="panel wallet-panel">
        <div class="panel-heading"><div><h2>Rekening dan e-wallet</h2><p>Nomor tujuan dienkripsi dan hanya ditampilkan tersamarkan.</p></div></div>
        @if (count($wallet['accounts']) > 0)
            <div class="table-scroll">
                <table>
                    <thead><tr><th>TUJUAN</th><th>PEMILIK</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($wallet['accounts'] as $account)
                        <tr>
                            <td><strong>{{ $account['channel_name'] }} · {{ $account['account_number_masked'] }}</strong>@if ($account['is_default'])<small class="cell-subtitle">Utama</small>@endif</td>
                            <td>{{ $account['account_holder_name'] }}</td>
                            <td><form method="POST" action="{{ route('transactions.payout-accounts.destroy', $account['id']) }}">@csrf @method('DELETE')<button class="text-link-static" type="submit">Hapus</button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="table-empty">Tambahkan rekening atau e-wallet untuk menyiapkan pencairan saldo digital.</p>
        @endif
        <form class="wallet-form" method="POST" action="{{ route('transactions.payout-accounts.store') }}">
            @csrf
            <label>Bank / e-wallet
                <select name="channel_code" required>
                    @foreach ($wallet['channels'] as $channel)
                        <option value="{{ $channel['code'] }}">{{ $channel['name'] }}</option>
                    @endforeach
                </select>
            </label>
            <label>Nama pemilik rekening
                <input name="account_holder_name" maxlength="120" required value="{{ old('account_holder_name') }}">
            </label>
            <label>Nomor rekening / HP e-wallet
                <input name="account_number" inputmode="numeric" maxlength="50" required value="{{ old('account_number') }}">
            </label>
            <button class="button button-primary" type="submit">Simpan tujuan</button>
        </form>
    </article>

    <article class="panel wallet-panel">
        <div class="panel-heading"><div><h2>Tarik saldo digital</h2><p>Minimum pencairan Rp{{ number_format($wallet['minimum_withdrawal'], 0, ',', '.') }}.</p></div></div>
        @if (! $wallet['payouts_enabled'])
            <div class="info-strip"><span class="info-icon">i</span><div><strong>Pencairan otomatis belum aktif</strong><p>Admin perlu mengaktifkan payout Xendit dan pembayaran digital sungguhan di server.</p></div></div>
        @elseif ($summary['available_balance'] < $wallet['minimum_withdrawal'])
            <div class="info-strip"><span class="info-icon">i</span><div><strong>Saldo belum mencapai minimum</strong><p>COD sudah diterima restoran secara tunai, jadi saldo COD tidak dicairkan lagi ke rekening.</p></div></div>
        @else
            <form class="wallet-form wallet-form-withdraw" method="POST" action="{{ route('transactions.payouts.store') }}">
                @csrf
                <label>Rekening tujuan
                    <select name="payout_account_id" required>
                        @foreach ($wallet['accounts'] as $account)
                            <option value="{{ $account['id'] }}" @selected($account['is_default'])>{{ $account['channel_name'] }} · {{ $account['account_number_masked'] }} · {{ $account['account_holder_name'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Jumlah pencairan (tersedia Rp{{ number_format($summary['available_balance'], 0, ',', '.') }})
                    <input type="number" name="amount" min="{{ $wallet['minimum_withdrawal'] }}" max="{{ $summary['available_balance'] }}" step="1" required>
                </label>
                <button class="button button-primary" type="submit" @disabled(count($wallet['accounts']) === 0)>Ajukan pencairan</button>
            </form>
        @endif
        <div class="wallet-history-heading"><h3>Riwayat pencairan</h3><span>Diproses Rp{{ number_format($summary['processing_amount'], 0, ',', '.') }} · ditransfer Rp{{ number_format($summary['paid_amount'], 0, ',', '.') }}</span></div>
        <div class="table-scroll">
            <table>
                <thead><tr><th>REFERENSI</th><th>JUMLAH</th><th>STATUS</th></tr></thead>
                <tbody>
                @forelse ($wallet['payouts'] as $payout)
                    <tr><td>{{ $payout['reference_id'] }}<small class="cell-subtitle">{{ $payout['account']['channel_name'] ?? 'Tujuan dihapus' }}</small></td><td>Rp{{ number_format($payout['amount'], 0, ',', '.') }}</td><td>{{ ucfirst($payout['status']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="table-empty">Belum ada pencairan saldo.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </article>
</section>

<section class="panel transaction-panel">
    <div class="panel-heading"><div><h2>Penerimaan terbaru</h2><p>Uang menu yang sudah disetor kurir atau diterima melalui pembayaran digital nyata.</p></div></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>PESANAN</th><th>PELANGGAN</th><th>JENIS PENERIMAAN</th><th>JUMLAH MENU</th><th>WAKTU</th></tr></thead>
            <tbody>
            @forelse ($wallet['receipts'] as $receipt)
                <tr>
                    <td><strong class="order-code">#{{ $receipt['code'] }}</strong></td>
                    <td>{{ $receipt['customer_name'] }}</td>
                    <td>{{ $receipt['settlement_type'] === 'cash' ? 'COD · disetor kurir' : 'Digital · terverifikasi' }}</td>
                    <td>Rp{{ number_format($receipt['amount'], 0, ',', '.') }}</td>
                    <td>{{ filled($receipt['received_at']) ? \Illuminate\Support\Carbon::parse($receipt['received_at'])->timezone(config('app.timezone'))->format('d M · H:i') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="table-empty">Belum ada dana pesanan yang tercatat diterima.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<section class="panel transaction-panel">
    <div class="panel-heading"><div><h2>Riwayat transaksi</h2><p>Penerimaan hari ini Rp{{ number_format($todayRevenue, 0, ',', '.') }} · pembayaran menunggu {{ $pendingPayments }}</p></div><span class="text-link-static">Terbaru</span></div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>ID TRANSAKSI</th><th>PELANGGAN</th><th>METODE</th><th>TOTAL PEMBAYARAN</th><th>STATUS</th><th>WAKTU</th></tr></thead>
            <tbody>
            @forelse ($payments as $payment)
                <tr>
                    <td><strong class="order-code">{{ $payment->reference }}</strong><small class="cell-subtitle">#{{ $payment->order?->code }}</small></td>
                    <td>{{ $payment->order?->customer_name ?? 'Pelanggan' }}</td>
                    <td>{{ strtoupper(str_replace('_', ' ', $payment->method)) }}</td>
                    <td>Rp{{ number_format($payment->amount, 0, ',', '.') }}</td>
                    <td><span class="status-pill {{ $payment->status === 'paid' ? 'status-delivered' : 'status-confirmed' }}">{{ $payment->provider === 'GoPAM Demo' && $payment->method !== 'cash' ? 'Simulasi' : ($payment->status === 'paid' ? 'Berhasil' : ucfirst($payment->status)) }}</span></td>
                    <td>{{ ($payment->paid_at ?? $payment->created_at)->format('d M · H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="table-empty">Belum ada transaksi.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $payments->links() }}</div>
</section>

<section class="info-strip"><span class="info-icon">i</span><div><strong>COD dan saldo digital dipisahkan</strong><p>COD yang sudah dibayarkan kurir ke restoran dihitung sebagai tunai diterima. Hanya pembayaran digital sungguhan dari provider yang masuk saldo pencairan.</p></div></section>
@endsection
