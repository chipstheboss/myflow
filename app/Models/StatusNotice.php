<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One status to tell a store. Its public_id stays the same for every try. */
class StatusNotice extends Model
{
    use BelongsToSeller, HasUlids;

    protected $fillable = ['connection_id', 'order_id', 'status', 'tracking_number', 'state', 'tries', 'next_at'];

    protected $attributes = ['state' => 'waiting', 'tries' => 0];

    public $incrementing = true;

    protected $keyType = 'int';

    public function uniqueIds(): array
    {
        return ['public_id'];
    }

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'next_at' => 'datetime'];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(Connection::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
