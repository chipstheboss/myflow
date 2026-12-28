<?php

namespace App\Stores;

use Illuminate\Support\Str;

/** An order from a customer who does not exist, for the test mode and the guided setup. */
final class FakeOrder
{
    public static function make(): IncomingOrder
    {
        return new IncomingOrder(
            'ESSAI-'.Str::upper(Str::random(6)), 'Cliente Essai', '+212600000000', 'Casablanca',
            '1 rue de l’Exemple', '249.00', [['name' => 'Écouteurs sans fil', 'quantity' => 1, 'unit_price' => '249.00']], true,
        );
    }
}
