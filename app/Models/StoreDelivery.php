<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** One request from a store. Sent again, it is recognised here. */
class StoreDelivery extends Model
{
    use BelongsToSeller;

    protected $fillable = ['connection_id', 'key', 'external_id', 'happened_at', 'waiting'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'waiting' => 'encrypted:array'];
    }
}
