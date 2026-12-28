<?php

namespace App\Support;

use Closure;
use Illuminate\Support\Facades\Auth;

/** The seller whose data may be read: the one logged in, or the one a job works for. */
class Tenant
{
    private ?int $sellerId = null;

    public function id(): ?int
    {
        // Always the sellers' login: an admin with the same number is not that seller.
        return $this->sellerId ?? Auth::guard('web')->id();
    }

    public function run(int $sellerId, Closure $work): mixed
    {
        $previous = $this->sellerId;
        $this->sellerId = $sellerId;

        try {
            return $work();
        } finally {
            $this->sellerId = $previous;
        }
    }
}
