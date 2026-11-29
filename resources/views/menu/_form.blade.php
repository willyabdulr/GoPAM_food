@php
    $menuItem = $menuItem ?? null;
    $context = $context ?? 'create';
    $formId = 'menu-'.$context;
@endphp

<form class="menu-editor-form" method="POST" action="{{ $action }}">
    @csrf
    @if (($method ?? 'POST') !== 'POST')
        @method($method)
    @endif
    <input type="hidden" name="form_context" value="{{ $context }}">

    <div class="menu-form-grid">
        <label class="menu-field" for="{{ $formId }}-name">
            <span>Nama menu</span>
            <input id="{{ $formId }}-name" name="name" maxlength="120" required value="{{ old('name', $menuItem?->name) }}" placeholder="Contoh: Nasi ayam sambal matah">
            @error('name')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="menu-field" for="{{ $formId }}-category">
            <span>Kategori</span>
            <input id="{{ $formId }}-category" name="category" maxlength="60" required value="{{ old('category', $menuItem?->category ?? 'Makanan utama') }}" placeholder="Makanan utama">
            @error('category')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="menu-field" for="{{ $formId }}-price">
            <span>Harga (Rp)</span>
            <input id="{{ $formId }}-price" name="price" type="number" min="1000" max="10000000" step="1" required value="{{ old('price', $menuItem?->price) }}" placeholder="32000">
            @error('price')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        @if ($context === 'create')
            <label class="menu-field" for="{{ $formId }}-stock">
                <span>Stok awal (porsi)</span>
                <input id="{{ $formId }}-stock" name="stock" type="number" min="0" max="10000" step="1" required value="{{ old('stock', 0) }}">
                @error('stock')<small class="field-error">{{ $message }}</small>@enderror
            </label>
        @endif

        <label class="menu-field menu-field-wide" for="{{ $formId }}-description">
            <span>Deskripsi</span>
            <textarea id="{{ $formId }}-description" name="description" rows="2" maxlength="1000" placeholder="Jelaskan isi dan keunggulan menu">{{ old('description', $menuItem?->description) }}</textarea>
            @error('description')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="menu-field" for="{{ $formId }}-image-url">
            <span>URL gambar (opsional)</span>
            <input id="{{ $formId }}-image-url" name="image_url" type="url" maxlength="2048" value="{{ old('image_url', $menuItem?->image_url) }}" placeholder="https://...">
            @error('image_url')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="menu-field" for="{{ $formId }}-badge">
            <span>Lencana menu (opsional)</span>
            <input id="{{ $formId }}-badge" name="badge" maxlength="40" value="{{ old('badge', $menuItem?->badge) }}" placeholder="Terlaris">
            @error('badge')<small class="field-error">{{ $message }}</small>@enderror
        </label>

        <label class="menu-checkbox" for="{{ $formId }}-spicy">
            <input id="{{ $formId }}-spicy" name="is_spicy" type="checkbox" value="1" @checked(old('is_spicy', $menuItem?->is_spicy ?? false))>
            <span>Menu ini pedas</span>
        </label>
    </div>

    <div class="menu-form-actions">
        <button class="button button-primary" type="submit">{{ $submitLabel }}</button>
        @if ($context === 'edit')
            <a class="button button-outline" href="{{ route('menu.index') }}">Batal</a>
        @endif
    </div>
</form>
