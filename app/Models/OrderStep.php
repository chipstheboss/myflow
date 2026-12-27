<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of an order's journey. */
class OrderStep extends Model
{
    use BelongsToSeller;

    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'type', 'source', 'simulated', 'text', 'detail'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    protected function casts(): array
    {
        return ['simulated' => 'boolean', 'created_at' => 'datetime'];
    }
}
