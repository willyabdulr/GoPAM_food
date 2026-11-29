<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Web\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Admin\OperationsController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DeliveryController;
use App\Http\Controllers\Web\MenuController;
use App\Http\Controllers\Web\OrderController;
use App\Http\Controllers\Web\RestaurantProfileController;
use App\Http\Controllers\Web\RestaurantWalletController;
use App\Http\Controllers\Web\TransactionController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');

Route::middleware('auth')->group(function (): void {
    Route::get('/', function (Request $request): RedirectResponse {
        return redirect()->route($request->user()->role === 'admin' ? 'admin.dashboard' : 'dashboard');
    });
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});

Route::middleware(['auth', 'role:restaurant_owner'])->group(function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/orders', [OrderController::class, 'index'])->name('orders.index');
    Route::patch('/orders/{foodOrder}/status', [OrderController::class, 'updateStatus'])->name('orders.status');
    Route::get('/menu', [MenuController::class, 'index'])->name('menu.index');
    Route::post('/menu', [MenuController::class, 'store'])->name('menu.store');
    Route::get('/menu/{menuItem}/edit', [MenuController::class, 'edit'])->name('menu.edit');
    Route::put('/menu/{menuItem}', [MenuController::class, 'update'])->name('menu.update');
    Route::patch('/menu/{menuItem}/stock', [MenuController::class, 'updateStock'])->name('menu.stock');
    Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::post('/transactions/payout-accounts', [RestaurantWalletController::class, 'storeAccount'])
        ->name('transactions.payout-accounts.store');
    Route::delete('/transactions/payout-accounts/{account}', [RestaurantWalletController::class, 'deleteAccount'])
        ->name('transactions.payout-accounts.destroy');
    Route::post('/transactions/payouts', [RestaurantWalletController::class, 'withdraw'])
        ->middleware('throttle:5,1')->name('transactions.payouts.store');
    Route::get('/delivery', [DeliveryController::class, 'index'])->name('delivery.index');
    Route::get('/profile', [RestaurantProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profile', [RestaurantProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/reverse-address', [RestaurantProfileController::class, 'reverseAddress'])
        ->middleware('throttle:30,1')->name('profile.reverse-address');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/accounts', [AdminAccountController::class, 'index'])->name('accounts.index');
    Route::get('/accounts/create', [AdminAccountController::class, 'create'])->name('accounts.create');
    Route::post('/accounts', [AdminAccountController::class, 'store'])->name('accounts.store');
    Route::get('/accounts/{user}/edit', [AdminAccountController::class, 'edit'])->name('accounts.edit');
    Route::put('/accounts/{user}', [AdminAccountController::class, 'update'])->name('accounts.update');
    Route::patch('/accounts/{user}/status', [AdminAccountController::class, 'toggleStatus'])->name('accounts.status');
    Route::get('/orders', [OperationsController::class, 'orders'])->name('orders.index');
    Route::get('/transactions', [OperationsController::class, 'transactions'])->name('transactions.index');
    Route::get('/activity', [OperationsController::class, 'activity'])->name('activity.index');
});
