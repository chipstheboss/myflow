<?php

namespace App\Enums;

enum ConnectionState: string
{
    case None = 'none';
    case Connected = 'connected';
    case Problem = 'problem';
}
