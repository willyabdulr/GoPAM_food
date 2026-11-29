<?php

namespace App\Providers;

use App\Models\FoodOrder;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\URL;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (app()->environment('production')) {
            URL::forceScheme('https');
        }
        
        View::composer('layouts.app', function ($view): void {
            $user = auth()->user();
            $pendingOrderCount = $user === null || $user->role !== 'restaurant_owner'
                ? 0
                : FoodOrder::query()
                    ->whereHas('restaurant', fn ($query) => $query->where('user_id', $user->id))
                    ->whereIn('status', ['confirmed', 'preparing'])
                    ->count();

            $view->with('pendingOrderCount', $pendingOrderCount);
        });
    }
}
