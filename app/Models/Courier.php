<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Courier extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'name', 'phone', 'vehicle', 'plate_number', 'rating',
        'completed_deliveries', 'is_available', 'latitude', 'longitude',
        'home_address', 'home_latitude', 'home_longitude', 'location_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'decimal:1',
            'is_available' => 'boolean',
            'location_updated_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(FoodOrder::class);
    }

    public function payoutAccounts(): HasMany
    {
        return $this->hasMany(CourierPayoutAccount::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(CourierPayout::class);
    }
}
