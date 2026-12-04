<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebhookEvent extends Model
{
    protected $fillable = ['source', 'event', 'reference', 'verified', 'status_code', 'payload_hash', 'received_at'];

    protected function casts(): array
    {
        return [
            'verified' => 'boolean',
            'received_at' => 'datetime',
        ];
    }
}
