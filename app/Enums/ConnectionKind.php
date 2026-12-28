<?php

namespace App\Enums;

/** Which store type or delivery company it is stays in the connection's "company". */
enum ConnectionKind: string
{
    case Store = 'store';
    case Courier = 'courier';
    case Whatsapp = 'whatsapp';
}
