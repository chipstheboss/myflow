<?php

use App\Couriers\Companies\DemoA;
use App\Couriers\Companies\DemoB;

return [
    // One line per delivery company: see docs/add-a-courier.md. The word on the left is saved with each parcel, so never change it.
    'companies' => [
        'demo_a' => DemoA::class,
        'demo_b' => DemoB::class,
    ],

    // The page that moves simulated parcels. Off in production unless DEMO_PAGE=true.
    'demo_page' => (bool) env('DEMO_PAGE', env('APP_ENV', 'production') !== 'production'),
    // Where the simulated company sends its news: our own web service, seen from the worker.
    'demo_address' => env('DEMO_ADDRESS', 'http://web'),
];
