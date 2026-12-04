<?php

use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Web\Admin\AccountController as AdminAccountController;
use App\Http\Controllers\Web\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Web\Admin\OperationsController;
use App\Http\Controllers\Web\Admin\ReportsController as AdminReportsController;
use App\Http\Controllers\Web\Admin\SystemHealthController;
use App\Http\Controllers\Web\Admin\TwoFactorController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\DeliveryController;
use App\Http\Controllers\Web\MenuController;
use App\Http\Controllers\Web\OrderController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\RestaurantProfileController;
use App\Http\Controllers\Web\RestaurantWalletController;
use App\Http\Controllers\Web\TransactionController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.store');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('throttle:10,1')->name('verification.verify');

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
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'download'])->name('reports.export');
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

Route::middleware(['auth', 'role:admin', 'admin.two_factor'])->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/security/two-factor', [TwoFactorController::class, 'settings'])->name('security.two-factor.settings');
    Route::post('/security/two-factor/setup', [TwoFactorController::class, 'confirmSetup'])
        ->middleware('throttle:6,1')->name('security.two-factor.setup');
    Route::get('/security/two-factor/challenge', [TwoFactorController::class, 'challenge'])->name('security.two-factor.challenge');
    Route::post('/security/two-factor/challenge', [TwoFactorController::class, 'verify'])
        ->middleware('throttle:6,1')->name('security.two-factor.verify');
    Route::post('/security/two-factor/disable', [TwoFactorController::class, 'disable'])
        ->middleware('throttle:6,1')->name('security.two-factor.disable');

    Route::get('/', [AdminDashboardController::class, 'index'])->middleware('admin.permission:dashboard.view')->name('dashboard');
    Route::get('/accounts', [AdminAccountController::class, 'index'])->middleware('admin.permission:accounts.view')->name('accounts.index');
    Route::get('/accounts/create', [AdminAccountController::class, 'create'])->middleware('admin.permission:accounts.manage')->name('accounts.create');
    Route::post('/accounts', [AdminAccountController::class, 'store'])->middleware('admin.permission:accounts.manage')->name('accounts.store');
    Route::get('/accounts/{user}/edit', [AdminAccountController::class, 'edit'])->middleware('admin.permission:accounts.manage')->name('accounts.edit');
    Route::put('/accounts/{user}', [AdminAccountController::class, 'update'])->middleware('admin.permission:accounts.manage')->name('accounts.update');
    Route::delete('/accounts/{user}', [AdminAccountController::class, 'destroy'])->middleware('admin.permission:accounts.manage')->name('accounts.destroy');
    Route::patch('/accounts/{user}/status', [AdminAccountController::class, 'toggleStatus'])->middleware('admin.permission:accounts.manage')->name('accounts.status');
    Route::post('/accounts/{user}/revoke-access', [AdminAccountController::class, 'revokeAccess'])
        ->middleware('admin.permission:accounts.manage')->name('accounts.revoke-access');
    Route::post('/accounts/{user}/reset-two-factor', [AdminAccountController::class, 'resetTwoFactor'])
        ->middleware('admin.permission:accounts.manage')->name('accounts.reset-two-factor');

    Route::get('/orders', [OperationsController::class, 'orders'])->middleware('admin.permission:orders.view')->name('orders.index');
    Route::get('/orders/{foodOrder}', [OperationsController::class, 'order'])->middleware('admin.permission:orders.view')->name('orders.show');
    Route::patch('/orders/{foodOrder}/courier', [OperationsController::class, 'assignCourier'])
        ->middleware('admin.permission:orders.manage')->name('orders.courier');
    Route::patch('/orders/{foodOrder}/cancel', [OperationsController::class, 'cancelOrder'])
        ->middleware('admin.permission:orders.manage')->name('orders.cancel');
    Route::get('/transactions', [OperationsController::class, 'transactions'])->middleware('admin.permission:transactions.view')->name('transactions.index');
    Route::post('/transactions/payments/{payment}/reconcile', [OperationsController::class, 'reconcilePayment'])
        ->middleware(['admin.permission:transactions.reconcile', 'throttle:20,1'])->name('transactions.reconcile');
    Route::post('/transactions/restaurant-payouts/{payout}/follow-up', [OperationsController::class, 'restaurantPayoutFollowUp'])
        ->middleware('admin.permission:transactions.reconcile')->name('transactions.restaurant-payout-follow-up');
    Route::post('/transactions/courier-payouts/{payout}/follow-up', [OperationsController::class, 'courierPayoutFollowUp'])
        ->middleware('admin.permission:transactions.reconcile')->name('transactions.courier-payout-follow-up');
    Route::get('/reports', [AdminReportsController::class, 'index'])->middleware('admin.permission:reports.view')->name('reports.index');
    Route::get('/reports/export', [AdminReportsController::class, 'download'])->middleware('admin.permission:reports.view')->name('reports.export');
    Route::get('/reports/csv', [AdminReportsController::class, 'csv'])->middleware('admin.permission:reports.view')->name('reports.csv');
    Route::get('/activity', [OperationsController::class, 'activity'])->middleware('admin.permission:activity.view')->name('activity.index');
    Route::get('/health', [SystemHealthController::class, 'index'])->middleware('admin.permission:health.view')->name('health.index');
});
