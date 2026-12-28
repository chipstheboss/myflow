<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    use BelongsToSeller;

    protected $fillable = ['order_id', 'run_id', 'position', 'text_hash', 'text', 'status', 'external_id'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
