<?php

namespace App\Models;

use App\Enums\OrderEventType;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEvent extends Model
{
    use BelongsToSeller;

    protected $fillable = ['order_id', 'type', 'key', 'processed_at'];

    protected function casts(): array
    {
        return ['type' => OrderEventType::class, 'processed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
