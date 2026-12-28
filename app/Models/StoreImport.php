<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/** A file the seller sent. Its orders are kept, encrypted, only until the last one is saved. */
class StoreImport extends Model
{
    use BelongsToSeller;

    protected $fillable = ['connection_id', 'start', 'rows', 'total', 'done', 'added', 'failed', 'finished_at'];

    protected $attributes = ['done' => 0, 'added' => 0, 'failed' => 0];

    protected $hidden = ['rows'];

    protected function casts(): array
    {
        return ['start' => 'boolean', 'rows' => 'encrypted:array', 'finished_at' => 'datetime'];
    }
}
