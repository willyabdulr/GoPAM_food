<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class FoodOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'restaurant_id', 'courier_id', 'code', 'customer_name', 'customer_phone',
        'promotion_id', 'promotion_title', 'promotion_code',
        'delivery_address', 'delivery_latitude', 'delivery_longitude', 'customer_note',
        'item_subtotal', 'delivery_fee', 'service_fee', 'discount_amount', 'grand_total',
        'delivery_distance_km', 'courier_earning',
        'eta_minute', 'eta_latest', 'status', 'payment_method', 'payment_status',
        'confirmed_at', 'preparing_at', 'picked_up_at', 'delivered_at', 'cancelled_at',
        'cod_restaurant_paid_at', 'cod_customer_paid_at',
    ];

    protected function casts(): array
    {
        return [
            'item_subtotal' => 'integer',
            'delivery_fee' => 'integer',
            'service_fee' => 'integer',
            'discount_amount' => 'integer',
            'grand_total' => 'integer',
            'delivery_distance_km' => 'decimal:2',
            'courier_earning' => 'integer',
            'confirmed_at' => 'datetime',
            'preparing_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cod_restaurant_paid_at' => 'datetime',
            'cod_customer_paid_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function promotion(): BelongsTo
    {
        return $this->belongsTo(RestaurantPromotion::class, 'promotion_id');
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->oldest();
    }

    public function payment(): HasOne
    {
        return $this->hasOne(Payment::class);
    }
}
