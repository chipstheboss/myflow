<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** A platform that a seller uses and MyFlow does not know yet. */
class StoreRequest extends Model
{
    use BelongsToSeller;

    protected $fillable = ['name', 'name_key'];
}
