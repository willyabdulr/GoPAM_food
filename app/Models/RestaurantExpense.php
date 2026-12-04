<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RestaurantExpense extends Model
{
    use HasFactory;

    protected $fillable = ['restaurant_id', 'created_by', 'business_date', 'description', 'amount'];

    protected function casts(): array
    {
        return ['business_date' => 'date', 'amount' => 'integer'];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
