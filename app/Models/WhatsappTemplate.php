<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;

/**
 * One text that Meta must accept before it can be sent. A changed text is another row.
 *
 * Status: new (not given to Meta yet), pending, approved, paused, rejected, or
 * doubtful (just refused at sending, to be asked again).
 */
class WhatsappTemplate extends Model
{
    use BelongsToSeller;

    protected $fillable = ['connection_id', 'hash', 'name', 'language', 'text', 'buttons', 'status'];

    protected function casts(): array
    {
        return ['buttons' => 'array'];
    }
}
