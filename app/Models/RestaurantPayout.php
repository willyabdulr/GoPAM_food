<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantPayout extends Model
{
    protected $fillable = [
        'restaurant_id', 'restaurant_payout_account_id', 'amount', 'status', 'provider',
        'reference_id', 'idempotency_key', 'provider_idempotency_key',
        'provider_payout_id', 'provider_status', 'failure_code', 'requested_at', 'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(RestaurantPayoutAccount::class, 'restaurant_payout_account_id');
    }
}
