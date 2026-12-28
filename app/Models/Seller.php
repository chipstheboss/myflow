<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class Seller extends Authenticatable
{
    use HasFactory;

    public const LAST_STEP = 5;

    protected $fillable = ['name', 'email', 'password', 'shop_name', 'shop_city', 'shop_phone', 'setup_step', 'setup_completed_at', 'courier'];

    protected $hidden = ['password', 'remember_token'];

    protected $attributes = ['setup_step' => 1];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'setup_step' => 'integer', 'setup_completed_at' => 'datetime', 'blocked_at' => 'datetime'];
    }

    public function reachStep(int $step): void
    {
        $this->update(['setup_step' => max($this->setup_step, $step)]);
    }
}
