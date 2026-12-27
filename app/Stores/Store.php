<?php

namespace App\Stores;

use Illuminate\Validation\ValidationException;

interface Store
{
    /**
     * @param  array<string, mixed>  $content  what the store sent
     *
     * @throws ValidationException when something is missing
     */
    public function readOrder(array $content): IncomingOrder;
}
