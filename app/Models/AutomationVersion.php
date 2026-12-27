<?php

namespace App\Models;

use App\Models\Concerns\BelongsToSeller;
use Illuminate\Database\Eloquent\Model;
use LogicException;

class AutomationVersion extends Model
{
    use BelongsToSeller;

    public const UPDATED_AT = null;

    protected $fillable = ['automation_id', 'number', 'definition'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('A version never changes: publish a new one.'));
    }

    protected function casts(): array
    {
        return ['definition' => 'array'];
    }
}
