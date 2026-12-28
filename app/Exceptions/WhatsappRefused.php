<?php

namespace App\Exceptions;

/** WhatsApp said no, and the same request would get the same answer until somebody changes something. */
class WhatsappRefused extends NotDelivered
{
    /** @param string $problem "template", or what is wrong with the connection: a key of connections.problem */
    public function __construct(public readonly string $problem)
    {
        parent::__construct();
    }
}
