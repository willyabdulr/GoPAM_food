<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Workspace') · GoPAM food</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
@php($isAdmin = auth()->user()->role === 'admin')
@php($profileUrl = $isAdmin ? route('admin.accounts.edit', auth()->user()) : route('profile.edit'))
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ $isAdmin ? route('admin.dashboard') : route('dashboard') }}">
            <span class="brand-mark">G</span>
            <span><strong>GoPAM food</strong><small>{{ $isAdmin ? 'PLATFORM CONTROL' : 'BUSINESS FOODTECH' }}</small></span>
        </a>

        <div class="restaurant-switch">
            @if ($isAdmin)
                <strong>Pusat administrasi</strong>
                <span>Kelola seluruh platform</span>
            @else
                <strong>{{ $restaurant->name ?? 'Dapur Nusantara' }}</strong>
                <span>{{ $restaurant->city ?? 'Bandung' }} <span aria-hidden="true">⌄</span></span>
            @endif
        </div>

        <p class="sidebar-label">{{ $isAdmin ? 'PUSAT ADMIN' : 'RUANG KERJA' }}</p>
        <nav class="side-nav" aria-label="Navigasi utama">
            @if ($isAdmin)
                <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}"><span>▦</span>Ringkasan</a>
                <a class="{{ request()->routeIs('admin.accounts.*') ? 'active' : '' }}" href="{{ route('admin.accounts.index') }}"><span>♙</span>Semua akun</a>
                <a class="{{ request()->routeIs('admin.orders.*') ? 'active' : '' }}" href="{{ route('admin.orders.index') }}"><span>▢</span>Semua pesanan</a>
                <a class="{{ request()->routeIs('admin.transactions.*') ? 'active' : '' }}" href="{{ route('admin.transactions.index') }}"><span>Rp</span>Keuangan</a>
                <a class="{{ request()->routeIs('admin.activity.*') ? 'active' : '' }}" href="{{ route('admin.activity.index') }}"><span>◷</span>Aktivitas</a>
            @else
                <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span>▦</span>Dashboard</a>
                <a class="{{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}"><span>▢</span>Pesanan <b>{{ $pendingOrderCount ?? '' }}</b></a>
                <a class="{{ request()->routeIs('transactions.*') ? 'active' : '' }}" href="{{ route('transactions.index') }}"><span>¤</span>Transaksi</a>
                <a class="{{ request()->routeIs('delivery.*') ? 'active' : '' }}" href="{{ route('delivery.index') }}"><span>⌁</span>Kurir</a>
                <a class="{{ request()->routeIs('menu.*') ? 'active' : '' }}" href="{{ route('menu.index') }}"><span>☷</span>Menu & stok</a>
            @endif
        </nav>

        <div class="sidebar-promo">
            @if ($isAdmin)
                <strong>Operasional terpantau.</strong>
                <p>Akun, pesanan, pembayaran, dan aktivitas tercatat di satu tempat.</p>
                <a href="{{ route('admin.activity.index') }}">Lihat aktivitas <span aria-hidden="true">↗</span></a>
            @else
                <strong>Bisnis makin cerdas.</strong>
                <p>Data yang terhubung, keputusan lebih tepat.</p>
                <a href="{{ route('menu.index') }}">Kelola menu <span aria-hidden="true">↗</span></a>
            @endif
        </div>

        <a class="sidebar-account" href="{{ $profileUrl }}" aria-label="Ubah akun">
            <strong>{{ auth()->user()->name }}</strong>
            <span>{{ $isAdmin ? 'Administrator' : 'Pemilik restoran' }}</span>
            <div><i></i>Sistem terhubung</div>
        </a>
    </aside>

    <div class="workspace">
        <header class="topbar">
            <div class="breadcrumbs"><span>{{ $isAdmin ? 'Pusat admin' : 'Workspace' }}</span><span>/</span><strong>@yield('breadcrumb', 'Dashboard')</strong></div>
            <form class="global-search" action="{{ $isAdmin ? route('admin.accounts.index') : route('orders.index') }}" method="GET">
                <span aria-hidden="true">⌕</span>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $isAdmin ? 'Cari akun atau restoran...' : 'Cari pesanan atau transaksi...' }}" aria-label="Pencarian">
            </form>
            <div class="topbar-profile">
                <span class="notification-bell" aria-label="Notifikasi">♧</span>
                <a class="profile-copy profile-link" href="{{ $profileUrl }}" aria-label="Ubah akun">
                    <strong>{{ auth()->user()->name }}</strong>
                    <small>{{ $isAdmin ? 'Administrator GoPAM' : ($restaurant->name ?? 'GoPAM food') }}</small>
                </a>
                <a class="profile-mobile-link" href="{{ $profileUrl }}" aria-label="Ubah akun"><span aria-hidden="true">♙</span></a>
                <form method="POST" action="{{ route('logout') }}">@csrf<button class="logout-button" type="submit">Keluar</button></form>
            </div>
        </header>

        <main class="page-content">
            @if (session('success'))
                <div class="flash flash-success" role="status">{{ session('success') }}</div>
            @endif
            @if (session('error'))
                <div class="flash flash-error" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="flash flash-error" role="alert">{{ $errors->first() }}</div>
            @endif
            @yield('content')
        </main>
    </div>
</div>
</body>
</html>
