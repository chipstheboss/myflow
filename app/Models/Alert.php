<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Alert extends Model
{
    use BelongsToSeller;

    protected $fillable = ['order_id', 'key', 'text', 'is_test', 'done_at'];

    protected function casts(): array
    {
        return ['is_test' => 'boolean', 'done_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
