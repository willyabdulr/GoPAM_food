<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CourierController;
use App\Http\Controllers\Api\V1\CourierWalletController;
use App\Http\Controllers\Api\V1\EmailVerificationController;
use App\Http\Controllers\Api\V1\LocationController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PartnerController;
use App\Http\Controllers\Api\V1\PartnerWalletController;
use App\Http\Controllers\Api\V1\RestaurantController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::post('/auth/register', [AuthController::class, 'register'])->middleware('throttle:10,1');
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('/auth/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:3,1');
    Route::post('/webhooks/xendit/payments', [OrderController::class, 'paymentWebhook'])->middleware('throttle:120,1');
    Route::post('/webhooks/xendit/payouts', [CourierWalletController::class, 'webhook'])->middleware('throttle:120,1');
    Route::get('/restaurants', [RestaurantController::class, 'index']);
    Route::get('/restaurants/{restaurant}', [RestaurantController::class, 'show']);

    Route::middleware('api.token')->group(function (): void {
        Route::get('/me', [AuthController::class, 'me']);
        Route::delete('/auth/logout', [AuthController::class, 'logout']);
        Route::post('/location/reverse', [LocationController::class, 'reverse'])->middleware('throttle:30,1');

        Route::middleware('role:customer')->group(function (): void {
            Route::put('/me', [AuthController::class, 'updateProfile']);
            Route::post('/delivery/quote', [OrderController::class, 'deliveryQuote']);
            Route::get('/orders', [OrderController::class, 'index']);
            Route::post('/orders', [OrderController::class, 'store']);
            Route::get('/orders/{order}', [OrderController::class, 'show']);
            Route::post('/orders/{order}/payments', [OrderController::class, 'pay']);
            Route::post('/orders/{order}/cancel', [OrderController::class, 'cancel']);
        });

        Route::prefix('partner')->middleware('role:restaurant_owner')->group(function (): void {
            Route::get('/profile', [PartnerController::class, 'profile']);
            Route::put('/profile', [PartnerController::class, 'updateProfile']);
            Route::get('/dashboard', [PartnerController::class, 'dashboard']);
            Route::get('/orders', [PartnerController::class, 'orders']);
            Route::patch('/orders/{foodOrder}/status', [PartnerController::class, 'updateOrderStatus']);
            Route::get('/transactions', [PartnerController::class, 'transactions']);
            Route::get('/wallet', [PartnerWalletController::class, 'index']);
            Route::post('/payout-accounts', [PartnerWalletController::class, 'storeAccount']);
            Route::delete('/payout-accounts/{account}', [PartnerWalletController::class, 'deleteAccount']);
            Route::post('/payouts', [PartnerWalletController::class, 'withdraw'])->middleware('throttle:5,1');
            Route::get('/delivery', [PartnerController::class, 'delivery']);
            Route::get('/menu-items', [PartnerController::class, 'menuItems']);
            Route::post('/menu-items', [PartnerController::class, 'storeMenuItem']);
            Route::put('/menu-items/{menuItem}', [PartnerController::class, 'updateMenuItem']);
            Route::delete('/menu-items/{menuItem}', [PartnerController::class, 'deleteMenuItem']);
            Route::get('/promotions', [PartnerController::class, 'promotions']);
            Route::post('/promotions', [PartnerController::class, 'storePromotion']);
            Route::patch('/promotions/{promotion}', [PartnerController::class, 'updatePromotion']);
            Route::post('/expenses', [PartnerController::class, 'storeExpense']);
            Route::delete('/expenses/{expense}', [PartnerController::class, 'deleteExpense']);
        });

        Route::prefix('courier')->middleware('role:courier')->group(function (): void {
            Route::get('/profile', [CourierController::class, 'profile']);
            Route::put('/profile', [CourierController::class, 'updateProfile']);
            Route::get('/wallet', [CourierWalletController::class, 'index']);
            Route::post('/payout-accounts', [CourierWalletController::class, 'storeAccount']);
            Route::delete('/payout-accounts/{account}', [CourierWalletController::class, 'deleteAccount']);
            Route::post('/payouts', [CourierWalletController::class, 'withdraw'])->middleware('throttle:5,1');
            Route::get('/orders', [CourierController::class, 'orders']);
            Route::post('/orders/{foodOrder}/claim', [CourierController::class, 'claim']);
            Route::patch('/orders/{foodOrder}/status', [CourierController::class, 'updateStatus']);
            Route::patch('/location', [CourierController::class, 'updateLocation']);
        });
    });
});
