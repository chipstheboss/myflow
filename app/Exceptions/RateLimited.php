<?php

namespace App\Exceptions;

/** Too many requests. The company did nothing, and must be left alone for a while. */
class RateLimited extends NotDelivered
{
    public readonly int $seconds;

    public function __construct(int $seconds = 60)
    {
        parent::__construct();
        $this->seconds = max(10, min(3600, $seconds));
    }
}
