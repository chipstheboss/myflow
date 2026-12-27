<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** Orders for this city go to this company. */
class CityRule extends Model
{
    use BelongsToSeller;

    protected $fillable = ['city_key', 'city', 'company'];
}
