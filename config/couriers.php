<?php

use App\Couriers\Companies\Atlas;
use App\Couriers\Companies\DemoA;
use App\Couriers\Companies\DemoB;
use App\Couriers\Companies\Sendit;

return [
    // One line per delivery company: see docs/add-a-courier.md. The word on the left is saved with each parcel, so never change it.
    'companies' => [
        'sendit' => Sendit::class,
        'atlas' => Atlas::class,
        'demo_a' => DemoA::class,
        'demo_b' => DemoB::class,
    ],

    // Shown with their logo, but not connected: their documentation is missing. No key is asked for, because it would do nothing.
    // Once the class is written, the line moves above. Logos are in public/couriers, named after the word on the left.
    'soon' => [
        'ozon_express' => 'Ozon Express',
        'forcelog' => 'Forcelog',
        'cathedis' => 'Cathedis',
        'nexship' => 'Nexship',
    ],

    // The page that moves simulated parcels. Off in production unless DEMO_PAGE=true.
    'demo_page' => (bool) env('DEMO_PAGE', env('APP_ENV', 'production') !== 'production'),
    // Where the simulated company sends its news: our own web service, seen from the worker.
    'demo_address' => env('DEMO_ADDRESS', 'http://web'),
];
