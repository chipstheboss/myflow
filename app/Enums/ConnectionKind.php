<?php

namespace App\Enums;

enum ConnectionKind: string
{
    case Ellectroma = 'ellectroma';
    /** Any delivery company. Which one is in the connection's "company". */
    case Courier = 'courier';
}
