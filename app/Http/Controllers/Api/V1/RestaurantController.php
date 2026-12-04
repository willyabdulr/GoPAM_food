<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\RestaurantResource;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestaurantController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $restaurants = Restaurant::query()
            ->where('is_open', true)
            ->withCount([
                'orders as active_orders_count' => fn ($query) => $query->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup']),
            ])
            ->with(['menuItems' => fn ($query) => $query->where('is_available', true)->where('stock', '>', 0)->orderBy('name')])
            ->with(['promotions' => fn ($query) => $query
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->withCount(['orders as redeemed_count' => fn ($orders) => $orders->whereNotIn('status', ['awaiting_payment', 'cancelled'])])])
            ->orderBy('name')
            ->paginate(min($request->integer('per_page', 20), 50));

        return RestaurantResource::collection($restaurants)->response();
    }

    public function show(Restaurant $restaurant): JsonResponse
    {
        $restaurant->loadCount([
            'orders as active_orders_count' => fn ($query) => $query->whereIn('status', ['confirmed', 'preparing', 'ready_for_pickup']),
        ]);
        $restaurant->load([
            'menuItems' => fn ($query) => $query->where('is_available', true)->orderBy('category')->orderBy('name'),
            'promotions' => fn ($query) => $query
                ->where('is_active', true)
                ->where('starts_at', '<=', now())
                ->where('ends_at', '>=', now())
                ->withCount(['orders as redeemed_count' => fn ($orders) => $orders->whereNotIn('status', ['awaiting_payment', 'cancelled'])]),
        ]);

        return (new RestaurantResource($restaurant))->response();
    }
}
