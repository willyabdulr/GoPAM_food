<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Restaurant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MenuController extends Controller
{
    public function index(Request $request): View
    {
        $restaurant = $this->ownedRestaurant($request);

        return view('menu.index', [
            'restaurant' => $restaurant,
            'menuItems' => $restaurant->menuItems()->orderBy('category')->orderBy('name')->get(),
            'editingMenuItem' => null,
        ]);
    }

    public function edit(Request $request, MenuItem $menuItem): View
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($menuItem->restaurant_id === $restaurant->id, 404);

        return view('menu.index', [
            'restaurant' => $restaurant,
            'menuItems' => $restaurant->menuItems()->orderBy('category')->orderBy('name')->get(),
            'editingMenuItem' => $menuItem,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->menuRules(true));
        $data['is_spicy'] = $request->boolean('is_spicy');
        $data['is_available'] = $data['stock'] > 0;

        $this->ownedRestaurant($request)->menuItems()->create($data);

        return redirect()->route('menu.index')->with('success', 'Menu baru berhasil ditambahkan.');
    }

    public function update(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($menuItem->restaurant_id === $restaurant->id, 404);

        $data = $request->validate($this->menuRules());
        $data['is_spicy'] = $request->boolean('is_spicy');

        DB::transaction(function () use ($restaurant, $menuItem, $data): void {
            $lockedMenuItem = $restaurant->menuItems()
                ->whereKey($menuItem->id)
                ->lockForUpdate()
                ->firstOrFail();
            $data['is_available'] = array_key_exists('stock', $data)
                ? $data['stock'] > 0
                : $lockedMenuItem->stock > 0;
            $lockedMenuItem->update($data);
        });

        return redirect()->route('menu.index')->with('success', 'Menu dan harga berhasil diperbarui.');
    }

    public function updateStock(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $restaurant = $this->ownedRestaurant($request);
        abort_unless($menuItem->restaurant_id === $restaurant->id, 404);

        $data = $request->validate([
            'stock' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000'],
            'adjustment' => ['sometimes', 'required', 'integer', 'in:-1,1'],
        ]);
        if (array_key_exists('stock', $data) === array_key_exists('adjustment', $data)) {
            throw ValidationException::withMessages(['stock' => ['Pilih jumlah stok atau tombol tambah/kurang.']]);
        }

        $newStock = DB::transaction(function () use ($restaurant, $menuItem, $data): int {
            $lockedMenuItem = $restaurant->menuItems()
                ->whereKey($menuItem->id)
                ->lockForUpdate()
                ->firstOrFail();
            $stock = $data['stock'] ?? ($lockedMenuItem->stock + $data['adjustment']);
            if ($stock < 0 || $stock > 10000) {
                throw ValidationException::withMessages(['stock' => ['Stok harus berada di antara 0 dan 10.000.']]);
            }

            $lockedMenuItem->update(['stock' => $stock, 'is_available' => $stock > 0]);

            return $stock;
        });

        return back()->with('success', "Stok {$menuItem->name} berhasil diperbarui menjadi {$newStock}.");
    }

    /** @return array<string, array<int, string>> */
    private function menuRules(bool $stockRequired = false): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:1000'],
            'price' => ['required', 'integer', 'min:1000', 'max:10000000'],
            'stock' => [$stockRequired ? 'required' : 'sometimes', 'integer', 'min:0', 'max:10000'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'badge' => ['nullable', 'string', 'max:40'],
        ];
    }

    private function ownedRestaurant(Request $request): Restaurant
    {
        return Restaurant::query()->where('user_id', $request->user()->id)->firstOrFail();
    }
}
