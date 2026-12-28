<?php

namespace App\Stores\Types;

use App\Enums\StoreMode;
use App\Stores\Connector;

/** Orders taken by phone or in messages, written by the seller. */
class ByHand extends Connector
{
    protected const STEPS = ['open', 'press', 'fill'];

    public function mode(): StoreMode
    {
        return StoreMode::ByHand;
    }
}
