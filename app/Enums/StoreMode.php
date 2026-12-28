<?php

namespace App\Enums;

/** How the orders of a store arrive. */
enum StoreMode
{
    case Sends;
    case File;
    case ByHand;
}
