@extends('layouts.app')

@section('title', 'Menu & stok')
@section('breadcrumb', 'Menu')

@section('content')
<div class="page-heading">
    <div>
        <p class="eyebrow">KATALOG RESTORAN</p>
        <h1>Menu favorit, stok terkendali.</h1>
        <p>Harga dan ketersediaan tersinkron dengan aplikasi GoPAM food.</p>
    </div>
    <div class="open-indicator"><i></i> Data tersimpan di server</div>
</div>

<section class="restaurant-profile-card">
    <div class="restaurant-avatar">DN</div>
    <div>
        <span class="eyebrow">RESTORAN ANDA</span>
        <h2>{{ $restaurant->name }}</h2>
        <p>{{ $restaurant->description }}</p>
        <small>Rating {{ number_format((float) $restaurant->rating, 1, ',', '.') }} / 5 | {{ $restaurant->city }} | {{ $restaurant->prep_time_minutes }} menit persiapan</small>
    </div>
    <div class="profile-status {{ $restaurant->is_open ? 'is-open' : 'is-closed' }}">{{ $restaurant->is_open ? 'Buka sekarang' : 'Tutup' }}</div>
</section>

@if ($errors->any())
    <div class="flash flash-error" role="alert">
        <strong>Periksa kembali data menu.</strong>
        <ul>
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if ($editingMenuItem)
    <section class="panel menu-editor menu-editor-open" id="menu-editor">
        <div class="panel-heading">
            <div><h2>Ubah menu</h2><p>Perbarui detail dan harga {{ $editingMenuItem->name }}.</p></div>
            <span class="small-chip">Menu #{{ $editingMenuItem->id }}</span>
        </div>
        @include('menu._form', [
            'menuItem' => $editingMenuItem,
            'context' => 'edit',
            'action' => route('menu.update', $editingMenuItem),
            'method' => 'PUT',
            'submitLabel' => 'Simpan perubahan',
        ])
    </section>
@endif

<details class="panel menu-editor" id="menu-editor-create" @if(old('form_context') === 'create') open @endif>
    <summary class="menu-editor-summary">
        <span><strong>Tambah menu baru</strong><small>Masukkan nama, harga, kategori, dan stok awal.</small></span>
        <span class="button button-primary">+ Tambah menu</span>
    </summary>
    <div class="menu-editor-body">
        @include('menu._form', [
            'menuItem' => null,
            'context' => 'create',
            'action' => route('menu.store'),
            'method' => 'POST',
            'submitLabel' => 'Tambahkan ke menu',
        ])
    </div>
</details>

<section class="panel menu-panel">
    <div class="panel-heading">
        <div><h2>Daftar menu</h2><p>{{ $menuItems->count() }} menu terdaftar; stok mengikuti pesanan pelanggan.</p></div>
        <span class="small-chip">Tersinkron dengan Android</span>
    </div>
    <div class="menu-grid">
        @forelse ($menuItems as $item)
            <article class="menu-card">
                <div class="menu-card-visual {{ $loop->iteration % 2 ? 'visual-rice' : 'visual-bowl' }} {{ $item->image_url ? 'has-menu-image' : '' }}">
                    @if($item->image_url)
                        <img class="menu-card-image" src="{{ $item->image_url }}" alt="">
                    @else
                        <span aria-hidden="true">&#127869;</span>
                    @endif
                    @if ($item->badge)<span class="food-badge">{{ $item->badge }}</span>@endif
                    @if ($item->is_spicy)<span class="spicy-badge">Pedas</span>@endif
                </div>
                <div class="menu-card-copy">
                    <div>
                        <div class="menu-card-title-row">
                            <h3>{{ $item->name }}</h3>
                            <a class="menu-edit-link" href="{{ route('menu.edit', $item) }}">Ubah</a>
                        </div>
                        <span class="menu-category">{{ $item->category }}</span>
                        <p>{{ $item->description ?: 'Belum ada deskripsi menu.' }}</p>
                    </div>
                    <strong>Rp{{ number_format($item->price, 0, ',', '.') }}</strong>
                </div>
                <div class="menu-stock-row">
                    <span class="stock-pill {{ $item->stock > 5 ? 'stock-good' : ($item->stock > 0 ? 'stock-low' : 'stock-empty') }}">
                        {{ $item->stock > 0 ? $item->stock.' porsi tersedia' : 'Stok habis' }}
                    </span>
                    <div class="stock-controls">
                        <form method="POST" action="{{ route('menu.stock', $item) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="adjustment" value="-1">
                            <button class="button button-small button-outline stock-step" type="submit" aria-label="Kurangi satu {{ $item->name }}" @disabled($item->stock <= 0)>-</button>
                        </form>
                        <strong class="stock-count">{{ $item->stock }}</strong>
                        <form method="POST" action="{{ route('menu.stock', $item) }}">
                            @csrf @method('PATCH')
                            <input type="hidden" name="adjustment" value="1">
                            <button class="button button-small button-outline stock-step" type="submit" aria-label="Tambah satu {{ $item->name }}" @disabled($item->stock >= 10000)>+</button>
                        </form>
                    </div>
                </div>
                <form class="stock-form" method="POST" action="{{ route('menu.stock', $item) }}">
                    @csrf @method('PATCH')
                    <label for="stock-{{ $item->id }}">Atur jumlah stok</label>
                    <input id="stock-{{ $item->id }}" type="number" name="stock" min="0" max="10000" value="{{ $item->stock }}" required>
                    <button class="button button-small button-outline" type="submit">Simpan stok</button>
                </form>
            </article>
        @empty
            <div class="menu-empty-state">
                <strong>Belum ada menu.</strong>
                <p>Tambahkan menu pertama untuk mulai menerima pesanan dari pelanggan.</p>
            </div>
        @endforelse
    </div>
</section>
<section class="info-strip">
    <span class="info-icon" aria-hidden="true">&#10003;</span>
    <div><strong>Stok tersinkron untuk web dan Android.</strong><p>Stok otomatis berkurang saat pelanggan memesan dan dapat ditambah kembali dari halaman ini.</p></div>
</section>
@endsection
