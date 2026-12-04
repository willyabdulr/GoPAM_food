@extends('layouts.app')

@section('title', 'Keamanan admin')
@section('breadcrumb', 'Keamanan admin')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">KEAMANAN AKUN</p><h1>Autentikasi dua langkah</h1><p>Tambahkan kode authenticator setelah kata sandi untuk melindungi panel admin.</p></div>
</div>

<section class="panel security-panel">
    @if ($enabled)
        <div class="security-status"><span class="security-status-dot"></span><div><strong>Autentikasi dua langkah aktif</strong><small>Login admin meminta kode enam digit dari aplikasi authenticator.</small></div></div>
        <form method="POST" action="{{ route('admin.security.two-factor.disable') }}" class="security-form">
            @csrf
            <h2>Nonaktifkan authenticator</h2>
            <p>Masukkan kata sandi dan kode yang sedang berlaku. Tindakan ini akan dicatat di aktivitas admin.</p>
            <label class="profile-field">Kata sandi saat ini<input type="password" name="password" autocomplete="current-password" required></label>
            <label class="profile-field">Kode authenticator<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
            <button class="button button-danger" type="submit">Nonaktifkan 2FA</button>
        </form>
    @else
        <div class="security-status"><span class="security-status-dot security-status-dot-off"></span><div><strong>Autentikasi dua langkah belum aktif</strong><small>Tambahkan akun GoPAM ke Google Authenticator, Microsoft Authenticator, atau aplikasi TOTP lain.</small></div></div>
        <div class="security-secret-block"><span>Kunci setup manual</span><code>{{ $secret }}</code><small>Simpan hanya di perangkat authenticator pribadi. Jangan bagikan kunci ini.</small></div>
        <ol class="security-steps">
            <li>Buka aplikasi authenticator dan pilih tambah akun manual.</li>
            <li>Masukkan akun <strong>{{ auth()->user()->email }}</strong>, kunci di atas, jenis waktu (TOTP), 6 digit, interval 30 detik.</li>
            <li>Masukkan kode yang sedang tampil untuk mengaktifkan dan menguji setup.</li>
        </ol>
        <form method="POST" action="{{ route('admin.security.two-factor.setup') }}" class="security-form">
            @csrf
            <label class="profile-field">Kode enam digit<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required></label>
            <button class="button button-primary" type="submit">Aktifkan 2FA</button>
        </form>
    @endif
</section>
@endsection
