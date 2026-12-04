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
            'promotions' => $this->whenLoaded('promotions', fn (): array => $this->promotions
                ->filter(fn ($promotion): bool => $promotion->is_active
                    && $promotion->starts_at->lessThanOrEqualTo(now())
                    && $promotion->ends_at->greaterThanOrEqualTo(now())
                    && ($promotion->usage_limit === null || $promotion->redeemed_count < $promotion->usage_limit))
                ->map(fn ($promotion): array => [
                    'id' => $promotion->id,
                    'title' => $promotion->title,
                    'code' => $promotion->code,
                    'discount_type' => $promotion->discount_type,
                    'discount_value' => $promotion->discount_value,
                    'minimum_subtotal' => $promotion->minimum_subtotal,
                    'maximum_discount' => $promotion->maximum_discount,
                    'ends_at' => $promotion->ends_at->toIso8601String(),
                ])->values()->all()),
        ];
    }
}
