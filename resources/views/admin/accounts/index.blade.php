@extends('layouts.app')

@section('title', 'Kelola akun')
@section('breadcrumb', 'Semua akun')

@section('content')
<div class="page-heading">
    <div><p class="eyebrow">ADMINISTRASI</p><h1>Semua akun</h1><p>Kelola pelanggan, kurir, pemilik restoran, dan admin.</p></div>
    @if (auth()->user()->hasAdminPermission('accounts.manage'))<a class="button button-primary" href="{{ route('admin.accounts.create') }}">+ Buat akun</a>@endif
</div>

<section class="panel admin-section">
    <form class="admin-filters" method="GET" action="{{ route('admin.accounts.index') }}">
        <div class="table-search"><input type="search" name="q" value="{{ request('q') }}" placeholder="Nama, email, telepon, atau restoran"><button type="submit">Cari</button></div>
        <select name="role" aria-label="Filter peran">
            <option value="">Semua peran</option>
            @foreach ($roles as $role)
                <option value="{{ $role }}" @selected($currentRole === $role)>{{ match ($role) { 'admin' => 'Admin', 'restaurant_owner' => 'Pemilik restoran', 'courier' => 'Kurir', default => 'Pelanggan' } }}</option>
            @endforeach
        </select>
        <select name="status" aria-label="Filter status">
            <option value="">Semua status</option>
            <option value="active" @selected($currentStatus === 'active')>Aktif</option>
            <option value="inactive" @selected($currentStatus === 'inactive')>Nonaktif</option>
        </select>
        <button class="button button-outline button-small" type="submit">Terapkan</button>
    </form>

    <div class="panel-heading admin-list-heading">
        <div><h2>Daftar akun</h2><p>{{ number_format($accounts->total()) }} akun ditemukan. Riwayat pesanan dan transaksi tetap disimpan saat akun dihapus.</p></div>
    </div>
    <div class="table-scroll">
        <table>
            <thead><tr><th>NAMA / EMAIL</th><th>PERAN</th><th>PROFIL TERKAIT</th><th>STATUS</th><th>DIBUAT</th><th>AKSI</th></tr></thead>
            <tbody>
                @forelse ($accounts as $account)
                    @php($restaurant = $account->restaurants->first())
                    <tr>
                        <td><strong>{{ $account->name }}</strong><span class="cell-subtitle">{{ $account->email }} · {{ $account->phone }}</span></td>
                        <td>{{ match ($account->role) { 'admin' => 'Admin · '.$account->adminRoleLabel(), 'restaurant_owner' => 'Pemilik resto', 'courier' => 'Kurir', default => 'Pelanggan' } }}</td>
                        <td>
                            @if ($restaurant)
                                {{ $restaurant->name }}<span class="cell-subtitle">{{ $restaurant->city }}</span>
                            @elseif ($account->role === 'courier' && $account->courierProfile)
                                Kurir · {{ $account->courierProfile->vehicle }}
                            @else
                                <span class="muted-copy">—</span>
                            @endif
                        </td>
                        <td><span class="status-pill {{ $account->is_active ? 'status-enabled' : 'status-disabled' }}">{{ $account->is_active ? 'Aktif' : 'Nonaktif' }}</span></td>
                        <td>{{ $account->created_at?->format('d M Y') }}</td>
                        <td class="admin-row-actions">
                            @if (auth()->user()->hasAdminPermission('accounts.manage'))
                                <a class="button button-outline button-small" href="{{ route('admin.accounts.edit', $account) }}">Perbaiki</a>
                                <form method="POST" action="{{ route('admin.accounts.status', $account) }}">
                                    @csrf @method('PATCH')
                                    <button class="button {{ $account->is_active ? 'button-danger' : 'button-outline' }} button-small" type="submit">{{ $account->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                                </form>
                                @unless ($account->is(auth()->user()))
                                    <form method="POST" action="{{ route('admin.accounts.destroy', $account) }}" onsubmit="return confirm('Hapus akun ini? Data login dan rekening pencairan akan dihapus; riwayat pesanan dan transaksi tetap disimpan.');">
                                        @csrf @method('DELETE')
                                        <button class="button button-danger button-small" type="submit">Hapus</button>
                                    </form>
                                @endunless
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="table-empty">Tidak ada akun yang cocok dengan pencarian.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="pagination-row">{{ $accounts->links() }}</div>
</section>
@endsection
