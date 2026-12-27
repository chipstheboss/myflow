<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** One line of an order's journey. */
class OrderStep extends Model
{
    use BelongsToSeller;

    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'type', 'source', 'simulated', 'text'];

    protected function casts(): array
    {
        return ['simulated' => 'boolean', 'created_at' => 'datetime'];
    }
}
