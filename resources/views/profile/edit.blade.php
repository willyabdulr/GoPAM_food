@extends('layouts.app')

@section('title', 'Profil restoran')
@section('breadcrumb', 'Profil restoran')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">PENGATURAN PROFIL</p>
        <h1>Alamat restoran selalu tepat.</h1>
        <p>Perbarui alamat dan titik GPS agar pelanggan serta kurir menuju lokasi yang benar.</p>
    </div>
</div>

@if ($errors->any())
    <div class="flash flash-error" role="alert">
        <strong>Periksa kembali profil restoran.</strong>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif

<section class="panel profile-edit-panel">
    <div class="panel-heading">
        <div><h2>{{ $restaurant->name }}</h2><p>Alamat yang dipakai sebagai titik penjemputan kurir.</p></div>
    </div>
    <form method="POST" action="{{ route('profile.update') }}" class="profile-edit-form">
        @csrf
        @method('PUT')
        <label class="profile-field profile-field-wide">
            <span>Alamat lengkap restoran</span>
            <textarea id="restaurant-address" name="address" rows="3" required>{{ old('address', $restaurant->address) }}</textarea>
        </label>
        <label class="profile-field">
            <span>Kota</span>
            <input id="restaurant-city" name="city" value="{{ old('city', $restaurant->city) }}" required>
        </label>
        <label class="profile-field">
            <span>Nomor telepon restoran</span>
            <input name="phone" type="tel" value="{{ old('phone', $restaurant->phone) }}" required>
        </label>
        <div class="profile-field profile-field-wide">
            <span>Titik lokasi restoran</span>
            <p>Ketik alamat di kolom atas, ketuk titik pada peta, atau ambil lokasi perangkat. Alamat dan kota terisi otomatis setelah titik dipilih.</p>
            <button class="button button-outline" type="button" data-use-current-location data-latitude-input="restaurant-latitude" data-longitude-input="restaurant-longitude" data-address-input="restaurant-address" data-city-input="restaurant-city" data-location-message="restaurant-location-message">Gunakan lokasi perangkat ini</button>
            <small id="restaurant-location-message" role="status">{{ $restaurant->latitude && $restaurant->longitude ? 'Titik GPS sudah tersimpan.' : 'Titik GPS belum tersimpan.' }}</small>
        </div>
        <div id="profile-location-map" class="profile-location-map profile-field-wide"
            data-latitude="{{ old('latitude', $restaurant->latitude) }}"
            data-longitude="{{ old('longitude', $restaurant->longitude) }}"
            data-latitude-input-id="restaurant-latitude"
            data-longitude-input-id="restaurant-longitude"
            data-address-input-id="restaurant-address"
            data-city-input-id="restaurant-city"
            data-location-message-id="restaurant-location-message"
            data-reverse-url="{{ route('profile.reverse-address') }}"
            data-csrf-token="{{ csrf_token() }}"
            aria-label="Peta pemilihan titik lokasi restoran"></div>
        <label class="profile-field">
            <span>Latitude</span>
            <input id="restaurant-latitude" name="latitude" type="number" step="any" min="-90" max="90" value="{{ old('latitude', $restaurant->latitude) }}">
        </label>
        <label class="profile-field">
            <span>Longitude</span>
            <input id="restaurant-longitude" name="longitude" type="number" step="any" min="-180" max="180" value="{{ old('longitude', $restaurant->longitude) }}">
        </label>
        <div class="profile-field profile-field-wide profile-actions">
            <button class="button button-primary" type="submit">Simpan alamat restoran</button>
        </div>
    </form>
</section>
@endsection
