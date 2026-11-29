<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourierPayout extends Model
{
    protected $fillable = [
        'courier_id', 'courier_payout_account_id', 'amount', 'status', 'provider',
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

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function payoutAccount(): BelongsTo
    {
        return $this->belongsTo(CourierPayoutAccount::class, 'courier_payout_account_id');
    }
}
