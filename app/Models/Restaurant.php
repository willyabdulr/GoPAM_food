<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Restaurant extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'slug', 'description', 'address', 'city',
        'phone', 'rating', 'prep_time_minutes', 'is_open', 'latitude', 'longitude',
    ];

    protected function casts(): array
    {
        return ['rating' => 'decimal:1', 'is_open' => 'boolean'];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public function payoutAccounts(): HasMany
    {
        return $this->hasMany(RestaurantPayoutAccount::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(RestaurantPayout::class);
    }

    public function promotions(): HasMany
    {
        return $this->hasMany(RestaurantPromotion::class);
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(RestaurantExpense::class);
    }
}
