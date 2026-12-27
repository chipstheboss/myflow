<?php

namespace App\Stores;

use Illuminate\Support\Str;

/** Creates an order from a customer who does not exist. */
class SimulatedStore implements Store
{
    public function readOrder(array $content = []): IncomingOrder
    {
        return new IncomingOrder(
            'ESSAI-'.Str::upper(Str::random(6)), 'Cliente Essai', '+212600000000', 'Casablanca',
            '1 rue de l’Exemple', '249.00', [['name' => 'Écouteurs sans fil', 'quantity' => 1, 'unit_price' => '249.00']], true,
        );
    }
}
