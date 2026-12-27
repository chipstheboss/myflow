<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** What the seller answered for a city that a company writes differently. */
class CourierCity extends Model
{
    use BelongsToSeller;

    protected $fillable = ['company', 'city_key', 'city', 'courier_city_id'];
}
