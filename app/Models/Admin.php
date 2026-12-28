<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/** Runs the platform. Created only by the "admin:create" command, and never a seller. */
class Admin extends Authenticatable
{
    protected $fillable = ['email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
