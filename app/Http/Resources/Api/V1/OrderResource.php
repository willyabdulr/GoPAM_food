<?php

namespace App\Http\Resources\Api\V1;

use App\Services\DeliveryTrackingSnapshot;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tracking = app(DeliveryTrackingSnapshot::class)->for($this->resource);

        return [
            'id' => $this->id,
            'code' => $this->code,
            'restaurant' => $this->whenLoaded('restaurant', fn (): array => [
                'id' => $this->restaurant->id,
                'name' => $this->restaurant->name,
                'phone' => $this->restaurant->phone,
                'address' => $this->restaurant->address,
                'city' => $this->restaurant->city,
                'latitude' => $this->restaurant->latitude === null ? null : (float) $this->restaurant->latitude,
                'longitude' => $this->restaurant->longitude === null ? null : (float) $this->restaurant->longitude,
            ]),
            'customer_name' => $this->customer_name,
            'delivery_address' => $this->delivery_address,
            'customer_note' => $this->customer_note,
            'status' => $this->status,
            'payment_status' => $this->payment_status,
            'payment_method' => $this->payment_method,
            'payment' => $this->whenLoaded('payment', fn (): array => [
                'method' => $this->payment->method,
                'status' => $this->payment->status,
                'provider' => $this->payment->provider,
                'payment_url' => $this->payment->metadata['payment_url'] ?? null,
                'expires_at' => $this->payment->metadata['expires_at'] ?? null,
            ]),
            'item_subtotal' => $this->item_subtotal,
            'delivery_fee' => $this->delivery_fee,
            'delivery_distance_km' => $this->delivery_distance_km === null ? null : (float) $this->delivery_distance_km,
            'courier_earning' => (int) ($this->courier_earning ?: $this->delivery_fee),
            'service_fee' => $this->service_fee,
            'cod_restaurant_paid_at' => $this->cod_restaurant_paid_at?->toIso8601String(),
            'cod_customer_paid_at' => $this->cod_customer_paid_at?->toIso8601String(),
            'discount_amount' => $this->discount_amount,
            'promotion' => $this->promotion_title === null ? null : [
                'title' => $this->promotion_title,
                'code' => $this->promotion_code,
            ],
            'grand_total' => $this->grand_total,
            'eta_minute' => $this->eta_minute,
            'eta_latest' => $this->eta_latest,
            'tracking' => $tracking,
            'destination' => $tracking['destination'],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item): array => [
                'name' => $item->item_name,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
                'note' => $item->note,
            ])->all()),
            'courier' => $this->whenLoaded('courier', fn (): ?array => $this->courier === null ? null : [
                'name' => $this->courier->name,
                'phone' => $this->courier->phone,
                'vehicle' => $this->courier->vehicle,
                'plate_number' => $this->courier->plate_number,
                'rating' => (float) $this->courier->rating,
                'latitude' => $this->courier->latitude === null ? null : (float) $this->courier->latitude,
                'longitude' => $this->courier->longitude === null ? null : (float) $this->courier->longitude,
                'location_updated_at' => $this->courier->location_updated_at?->toIso8601String(),
            ]),
            'history' => OrderEventResource::collection($this->whenLoaded('events')),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
