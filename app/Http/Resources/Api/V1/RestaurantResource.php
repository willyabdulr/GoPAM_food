<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $queueOrders = (int) ($this->active_orders_count ?? 0);
        $etaMinute = $this->prep_time_minutes + min($queueOrders * 3, 30) + 8;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'address' => $this->address,
            'city' => $this->city,
            'rating' => (float) $this->rating,
            'is_open' => $this->is_open,
            'eta_minute' => $etaMinute,
            'eta_latest' => $etaMinute + 8,
            'queue_orders' => $queueOrders,
            'menu_items' => MenuItemResource::collection($this->whenLoaded('menuItems')),
        ];
    }
}
