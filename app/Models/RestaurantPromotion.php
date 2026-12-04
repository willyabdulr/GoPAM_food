<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantPromotion extends Model
{
    use HasFactory;

    protected $fillable = [
        'restaurant_id', 'title', 'code', 'discount_type', 'discount_value',
        'minimum_subtotal', 'maximum_discount', 'starts_at', 'ends_at',
        'usage_limit', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'integer',
            'minimum_subtotal' => 'integer',
            'maximum_discount' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'usage_limit' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(FoodOrder::class, 'promotion_id');
    }
}
