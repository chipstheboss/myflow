<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** A parcel as remembered by a simulated company. Only app/Couriers/Demo, the companies and the demo page use it. */
class DemoParcel extends Model
{
    use BelongsToSeller;

    protected $fillable = ['company', 'reference', 'tracking_number', 'word', 'moves', 'moved_at', 'updates_to'];

    protected $attributes = ['moves' => 0];

    protected function casts(): array
    {
        return ['moved_at' => 'datetime'];
    }
}
