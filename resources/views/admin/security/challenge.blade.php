@extends('layouts.app')

@section('title', 'Verifikasi admin')
@section('breadcrumb', 'Verifikasi')

@section('content')
<div class="page-heading"><div><p class="eyebrow">VERIFIKASI LOGIN</p><h1>Masukkan kode authenticator.</h1><p>Periksa aplikasi authenticator GoPAM di perangkat admin Anda.</p></div></div>
<section class="panel security-panel security-challenge-panel">
    <form method="POST" action="{{ route('admin.security.two-factor.verify') }}" class="security-form">
        @csrf
        <label class="profile-field">Kode enam digit<input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" autofocus required></label>
        <button class="button button-primary" type="submit">Verifikasi dan masuk</button>
    </form>
    <p class="security-help">Kode hanya dapat digunakan sekali dan berubah setiap 30 detik. Jika perangkat hilang, minta admin utama mereset 2FA akun.</p>
</section>
@endsection
