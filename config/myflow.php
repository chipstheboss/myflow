<?php

return [
    // The commit of the running images, given by the deployment.
    'release' => env('APP_RELEASE', 'local'),

    // "simulated" is the only version that exists today. Test orders always use it.
    'messenger' => env('MESSENGER_DRIVER', 'simulated'),

    // Signed orders older than this are refused.
    'signature_seconds' => 300,
    // How long the seller waits for the test order before we explain what to check.
    'store_check_seconds' => 120,

    // Times shown to sellers and the quiet hours. PHP's time zone data follows Morocco's changes.
    'timezone' => 'Africa/Casablanca',
    // Customers receive no message from the first hour until the second one.
    'quiet_hours' => [21, 9],
    'max_messages_per_order' => 5,
];
