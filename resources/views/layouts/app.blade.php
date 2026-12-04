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
@php($profileUrl = $isAdmin ? route('admin.security.two-factor.settings') : route('profile.edit'))
@php($searchRoute = $isAdmin ? (auth()->user()->hasAdminPermission('accounts.view') ? route('admin.accounts.index') : (auth()->user()->hasAdminPermission('orders.view') ? route('admin.orders.index') : route('admin.transactions.index'))) : route('orders.index'))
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
                <strong>{{ $restaurant->name ?? 'Restoran' }}</strong>
                <span>{{ $restaurant->city ?? '' }}</span>
            @endif
        </div>

        <p class="sidebar-label">{{ $isAdmin ? 'PUSAT ADMIN' : 'RUANG KERJA' }}</p>
        <nav class="side-nav" aria-label="Navigasi utama">
            @if ($isAdmin)
                @php($adminNavigation = [
                    ['permission' => 'dashboard.view', 'route' => 'admin.dashboard', 'pattern' => 'admin.dashboard', 'icon' => '▦', 'label' => 'Ringkasan'],
                    ['permission' => 'accounts.view', 'route' => 'admin.accounts.index', 'pattern' => 'admin.accounts.*', 'icon' => '♙', 'label' => 'Semua akun'],
                    ['permission' => 'orders.view', 'route' => 'admin.orders.index', 'pattern' => 'admin.orders.*', 'icon' => '▣', 'label' => 'Semua pesanan'],
                    ['permission' => 'transactions.view', 'route' => 'admin.transactions.index', 'pattern' => 'admin.transactions.*', 'icon' => 'Rp', 'label' => 'Keuangan'],
                    ['permission' => 'reports.view', 'route' => 'admin.reports.index', 'pattern' => 'admin.reports.*', 'icon' => '↓', 'label' => 'Laporan'],
                    ['permission' => 'health.view', 'route' => 'admin.health.index', 'pattern' => 'admin.health.*', 'icon' => '◉', 'label' => 'Kesehatan server'],
                    ['permission' => 'activity.view', 'route' => 'admin.activity.index', 'pattern' => 'admin.activity.*', 'icon' => '◷', 'label' => 'Aktivitas'],
                ])
                @foreach ($adminNavigation as $item)
                    @if (auth()->user()->hasAdminPermission($item['permission']))
                        <a class="{{ request()->routeIs($item['pattern']) ? 'active' : '' }}" href="{{ route($item['route']) }}"><span>{{ $item['icon'] }}</span>{{ $item['label'] }}</a>
                    @endif
                @endforeach
                <a class="{{ request()->routeIs('admin.security.*') ? 'active' : '' }}" href="{{ route('admin.security.two-factor.settings') }}"><span>⌑</span>Keamanan admin</a>
            @else
                <a class="{{ request()->routeIs('dashboard') ? 'active' : '' }}" href="{{ route('dashboard') }}"><span>▦</span>Dashboard</a>
                <a class="{{ request()->routeIs('orders.*') ? 'active' : '' }}" href="{{ route('orders.index') }}"><span>▣</span>Pesanan <b>{{ $pendingOrderCount ?? '' }}</b></a>
                <a class="{{ request()->routeIs('transactions.*') ? 'active' : '' }}" href="{{ route('transactions.index') }}"><span>Rp</span>Transaksi</a>
                <a class="{{ request()->routeIs('reports.*') ? 'active' : '' }}" href="{{ route('reports.index') }}"><span>↓</span>Laporan</a>
                <a class="{{ request()->routeIs('delivery.*') ? 'active' : '' }}" href="{{ route('delivery.index') }}"><span>⌁</span>Kurir</a>
                <a class="{{ request()->routeIs('menu.*') ? 'active' : '' }}" href="{{ route('menu.index') }}"><span>✦</span>Menu & stok</a>
            @endif
        </nav>

        <div class="sidebar-promo">
            @if ($isAdmin)
                <strong>Operasional terpantau.</strong>
                <p>Akun, pesanan, pembayaran, dan aktivitas tercatat di satu tempat.</p>
                @if (auth()->user()->hasAdminPermission('activity.view'))<a href="{{ route('admin.activity.index') }}">Lihat aktivitas →</a>@endif
            @else
                <strong>Bisnis makin cerdas.</strong>
                <p>Data yang terhubung, keputusan lebih tepat.</p>
                <a href="{{ route('menu.index') }}">Kelola menu →</a>
            @endif
        </div>

        <div class="sidebar-account">
            <strong>{{ auth()->user()->name }}</strong>
            <span>{{ $isAdmin ? auth()->user()->adminRoleLabel() : 'Pemilik restoran' }}</span>
            @if ($isAdmin && auth()->user()->hasAdminPermission('health.view'))
                <div><i></i><a href="{{ route('admin.health.index') }}">Status sistem</a></div>
            @elseif (! $isAdmin)
                <div><i></i>Sistem terhubung</div>
            @endif
        </div>
    </aside>

    <div class="workspace">
        <header class="topbar">
            <div class="breadcrumbs"><span>{{ $isAdmin ? 'Pusat admin' : 'Workspace' }}</span><span>/</span><strong>@yield('breadcrumb', 'Dashboard')</strong></div>
            <form class="global-search" action="{{ $searchRoute }}" method="GET">
                <span aria-hidden="true">⌕</span>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ $isAdmin ? 'Cari data platform...' : 'Cari pesanan atau transaksi...' }}" aria-label="Pencarian">
            </form>
            <div class="topbar-profile">
                <span class="notification-bell" aria-label="Notifikasi">♧</span>
                <a class="profile-copy profile-link" href="{{ $profileUrl }}" aria-label="Pengaturan keamanan akun">
                    <strong>{{ auth()->user()->name }}</strong>
                    <small>{{ $isAdmin ? auth()->user()->adminRoleLabel() : ($restaurant->name ?? 'GoPAM food') }}</small>
                </a>
                <a class="profile-mobile-link" href="{{ $profileUrl }}" aria-label="Pengaturan akun"><span aria-hidden="true">♙</span></a>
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