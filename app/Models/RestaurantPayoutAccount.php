<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RestaurantPayoutAccount extends Model
{
    protected $fillable = [
        'restaurant_id', 'channel_code', 'channel_type', 'channel_name',
        'account_holder_name', 'account_number', 'account_number_hash',
        'account_number_last_four', 'is_default', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'account_number' => 'encrypted',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(RestaurantPayout::class);
    }
}
