<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Masuk · GoPAM food</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="login-page">
<main class="login-card">
    <a class="brand login-brand" href="{{ route('login') }}">
        <span class="brand-mark">S</span>
        <span><strong>GoPAM food</strong><small>BUSINESS FOODTECH</small></span>
    </a>
    <p class="eyebrow">RUANG KERJA & PUSAT ADMIN</p>
    <h1>Selamat datang kembali.</h1>
    <p class="login-intro">Masuk untuk mengelola operasional restoran atau mengatur seluruh akun dan aktivitas GoPAM.</p>
    <form method="POST" action="{{ route('login.store') }}" class="login-form">
        @csrf
        <label for="email">Email</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" placeholder="nama@restoran.com" required autofocus autocomplete="username">
        @error('email')<p class="field-error">{{ $message }}</p>@enderror
        <label for="password">Kata sandi</label>
        <input id="password" name="password" type="password" placeholder="Masukkan kata sandi" required autocomplete="current-password">
        @error('password')<p class="field-error">{{ $message }}</p>@enderror
        <label class="remember-option"><input type="checkbox" name="remember" value="1"> Tetap masuk di perangkat ini</label>
        <button class="button button-primary button-wide" type="submit">Masuk ke GoPAM <span aria-hidden="true">→</span></button>
    </form>
    <p class="login-footnote">GoPAM food · Pesanan jelas, usaha lebih tenang.</p>
</main>
</body>
</html>
