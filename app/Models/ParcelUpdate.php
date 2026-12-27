<?php

namespace App\Models;

use App\Enums\ParcelStatus;
use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

class ParcelUpdate extends Model
{
    use BelongsToSeller;

    protected $fillable = ['parcel_id', 'key', 'status', 'original_status', 'happened_at', 'applied'];

    protected function casts(): array
    {
        return ['status' => ParcelStatus::class, 'happened_at' => 'datetime', 'applied' => 'boolean'];
    }
}
