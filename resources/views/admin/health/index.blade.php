@extends('layouts.app')

@section('title', 'Kesehatan server')
@section('breadcrumb', 'Kesehatan server')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">PEMANTAUAN PLATFORM</p><h1>Kesehatan server</h1><p>Pemeriksaan langsung saat halaman ini dibuka. Terakhir diperiksa {{ $checkedAt->format('d M Y, H:i:s') }}.</p></div>
    <a class="button button-outline" href="{{ route('admin.health.index') }}">Periksa lagi</a>
</div>

<section class="panel health-overview health-overview-{{ $overall }}">
    <div class="health-overview-icon" aria-hidden="true">{{ $overall === 'ok' ? '✓' : ($overall === 'warning' ? '!' : '×') }}</div>
    <div><strong>{{ $overall === 'ok' ? 'Semua pemeriksaan utama normal' : ($overall === 'warning' ? 'Ada hal yang perlu ditinjau' : 'Gangguan terdeteksi') }}</strong><p>Hasil ini mencakup koneksi DB, rute API, jangkauan gateway, penyimpanan antrean, konfigurasi webhook, dan mailer verifikasi akun.</p></div>
</section>

<section class="health-check-grid">
    @foreach ($checks as $check)
        <article class="panel health-check-card health-check-{{ $check['status'] }}">
            <div class="health-check-heading"><h2>{{ $check['label'] }}</h2><span class="status-pill">{{ $check['status'] === 'ok' ? 'Normal' : ($check['status'] === 'warning' ? 'Perlu ditinjau' : 'Gangguan') }}</span></div>
            <p>{{ $check['detail'] }}</p>
        </article>
    @endforeach
</section>

<section class="panel admin-section webhook-health-panel">
    <div class="panel-heading"><div><h2>Penerimaan webhook Xendit</h2><p>Hanya metadata ringkas disimpan; isi payload dan token tidak disimpan.</p></div></div>
    <div class="table-scroll"><table>
        <thead><tr><th>JENIS</th><th>WEBHOOK TERAKHIR TERVERIFIKASI</th><th>EVENT TERAKHIR</th><th>24 JAM TERAKHIR</th></tr></thead>
        <tbody>
            @foreach ($webhooks as $webhook)
                <tr>
                    <td>{{ $webhook['source'] === 'payment' ? 'Pembayaran' : 'Pencairan' }}</td>
                    <td>{{ $webhook['latest']?->format('d M Y, H:i:s') ?? 'Belum ada webhook tercatat' }}</td>
                    <td>{{ $webhook['event'] ?? '—' }}</td>
                    <td>{{ $webhook['recent_count'] === null ? 'Tabel log belum tersedia' : number_format($webhook['recent_count']).' event' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table></div>
    <p class="report-privacy-note">Status penyimpanan antrean tidak membuktikan proses worker masih hidup. Periksa log dan metrik proses Railway untuk memastikan worker berjalan.</p>
</section>
@endsection
