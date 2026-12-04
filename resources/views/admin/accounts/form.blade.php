@extends('layouts.app')

@php($editing = $user->exists)
@php($selectedRole = old('role', $user->role))
@section('title', $editing ? 'Perbaiki akun' : 'Buat akun')
@section('breadcrumb', $editing ? 'Perbaiki akun' : 'Buat akun')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">ADMINISTRASI</p><h1>{{ $editing ? 'Perbaiki akun' : 'Buat akun baru' }}</h1><p>Atur akses dan profil operasional tanpa menghilangkan riwayat akun.</p></div>
    <a class="button button-outline" href="{{ route('admin.accounts.index') }}">Kembali ke akun</a>
</div>

<form method="POST" action="{{ $editing ? route('admin.accounts.update', $user) : route('admin.accounts.store') }}" class="admin-account-form">
    @csrf
    @if ($editing) @method('PUT') @endif
    <section class="panel profile-edit-panel">
        <div class="panel-heading"><div><h2>Data akun</h2><p>Informasi untuk masuk dan menghubungi pengguna.</p></div></div>
        <div class="profile-edit-form">
            <label class="profile-field">Nama lengkap
                <input name="name" value="{{ old('name', $user->name) }}" maxlength="120" required>
            </label>
            <label class="profile-field">Email masuk
                <input type="email" name="email" value="{{ old('email', $user->email) }}" maxlength="255" autocomplete="email" required>
            </label>
            <label class="profile-field">Nomor telepon
                <input name="phone" value="{{ old('phone', $user->phone) }}" maxlength="30" required>
            </label>
            <label class="profile-field">Peran
                <select name="role" data-account-role-select required>
                    @foreach ($roles as $role)
                        <option value="{{ $role }}" @selected($selectedRole === $role)>{{ match ($role) { 'admin' => 'Administrator', 'restaurant_owner' => 'Pemilik restoran', 'courier' => 'Kurir', default => 'Pelanggan' } }}</option>
                    @endforeach
                </select>
                <small>Pemilik restoran akan memiliki profil restoran; kurir akan memiliki profil kendaraan.</small>
            </label>
            <label class="profile-field profile-field-wide">Kata sandi {{ $editing ? '(kosongkan jika tidak diubah)' : '' }}
                <input type="password" name="password" minlength="8" {{ $editing ? '' : 'required' }} autocomplete="new-password">
                <small>Minimal 8 karakter. Perubahan kata sandi akan mencabut token masuk aplikasi.</small>
            </label>
            <label class="profile-field profile-field-wide">Konfirmasi kata sandi
                <input type="password" name="password_confirmation" minlength="8" {{ $editing ? '' : 'required' }} autocomplete="new-password">
            </label>
            <label class="admin-checkbox profile-field-wide">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" @checked((bool) old('is_active', $user->is_active))>
                Akun aktif dan dapat masuk ke aplikasi
            </label>
        </div>
    </section>

    <section class="panel profile-edit-panel" data-account-role-section="admin" @if ($selectedRole !== 'admin') hidden @endif>
        <div class="panel-heading"><div><h2>Akses administrator</h2><p>Berikan izin sesuai tanggung jawab admin.</p></div></div>
        <div class="profile-edit-form">
            <label class="profile-field profile-field-wide">Tingkat akses
                <select name="admin_role">
                    @foreach ($adminRoles as $adminRole)
                        <option value="{{ $adminRole }}" @selected(old('admin_role', $user->admin_role ?? 'platform_admin') === $adminRole)>
                            {{ match ($adminRole) { 'platform_admin' => 'Admin utama · semua izin', 'operations_admin' => 'Admin operasional', 'finance_admin' => 'Admin keuangan', default => 'Admin dukungan · hanya baca' } }}
                        </option>
                    @endforeach
                </select>
                <small>Admin utama dapat mengelola tingkat akses. Perubahan akses mencabut sesi dan token.</small>
            </label>
            @if ($editing)
                <div class="profile-field profile-field-wide"><span>Status autentikasi dua langkah</span><small>{{ $user->admin_two_factor_confirmed_at ? 'Aktif sejak '.$user->admin_two_factor_confirmed_at->format('d M Y H:i') : 'Belum diaktifkan' }}</small></div>
            @endif
        </div>
    </section>

    <section class="panel profile-edit-panel" data-account-role-section="restaurant_owner" @if ($selectedRole !== 'restaurant_owner') hidden @endif>
        <div class="panel-heading"><div><h2>Profil restoran</h2><p>Isi bagian ini jika peran akun adalah pemilik restoran.</p></div></div>
        <div class="profile-edit-form">
            <label class="profile-field">Nama restoran
                <input name="restaurant_name" value="{{ old('restaurant_name', $restaurant?->name ?? '') }}" maxlength="120">
            </label>
            <label class="profile-field">Kota
                <input name="restaurant_city" value="{{ old('restaurant_city', $restaurant?->city ?? '') }}" maxlength="120">
            </label>
            <label class="profile-field profile-field-wide">Alamat
                <textarea name="restaurant_address" rows="2" maxlength="1000">{{ old('restaurant_address', $restaurant?->address ?? '') }}</textarea>
            </label>
            <label class="profile-field">Telepon restoran
                <input name="restaurant_phone" value="{{ old('restaurant_phone', $restaurant?->phone ?? '') }}" maxlength="30">
            </label>
            <label class="profile-field">Deskripsi
                <input name="restaurant_description" value="{{ old('restaurant_description', $restaurant?->description ?? '') }}" maxlength="1000">
            </label>
            <label class="admin-checkbox profile-field-wide">
                <input type="hidden" name="restaurant_is_open" value="0">
                <input type="checkbox" name="restaurant_is_open" value="1" @checked((bool) old('restaurant_is_open', $restaurant?->is_open ?? false))>
                Restoran dibuka untuk menerima pesanan
            </label>
        </div>
    </section>

    <section class="panel profile-edit-panel" data-account-role-section="courier" @if ($selectedRole !== 'courier') hidden @endif>
        <div class="panel-heading"><div><h2>Profil kurir</h2><p>Isi bagian ini jika peran akun adalah kurir.</p></div></div>
        <div class="profile-edit-form">
            <label class="profile-field">Kendaraan
                <input name="vehicle" value="{{ old('vehicle', $courier?->vehicle ?? '') }}" maxlength="60">
            </label>
            <label class="profile-field">Nomor polisi
                <input name="plate_number" value="{{ old('plate_number', $courier?->plate_number ?? '') }}" maxlength="15">
            </label>
            <label class="admin-checkbox profile-field-wide">
                <input type="hidden" name="courier_is_available" value="0">
                <input type="checkbox" name="courier_is_available" value="1" @checked((bool) old('courier_is_available', $courier?->is_available ?? false))>
                Kurir siap menerima penugasan
            </label>
        </div>
    </section>

    <div class="admin-form-actions">
        <a class="button button-outline" href="{{ route('admin.accounts.index') }}">Batal</a>
        <button class="button button-primary" type="submit">{{ $editing ? 'Simpan perubahan' : 'Buat akun' }}</button>
    </div>
</form>

@if ($editing)
    <section class="panel profile-edit-panel account-access-panel">
        <div class="panel-heading"><div><h2>Cabut akses perangkat</h2><p>Cabut token API dan sesi web akun tanpa menghapus akun.</p></div></div>
        <p class="muted-copy">Token API: {{ $apiTokenCount }} · Sesi web: {{ $sessionCount === null ? 'driver sesi bukan database' : $sessionCount }}</p>
        <form method="POST" action="{{ route('admin.accounts.revoke-access', $user) }}" onsubmit="return confirm('Cabut semua token API dan sesi web akun ini?')">
            @csrf<button class="button button-outline" type="submit">Cabut sesi dan token</button>
        </form>
        @if ($user->role === 'admin' && $user->admin_two_factor_confirmed_at)
            <form method="POST" action="{{ route('admin.accounts.reset-two-factor', $user) }}" onsubmit="return confirm('Reset autentikasi dua langkah akun admin ini?')">
                @csrf<button class="button button-danger" type="submit">Reset 2FA admin</button>
            </form>
        @endif
    </section>
@endif
@endsection
