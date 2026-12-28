<?php

return [
    // The commit of the running images, given by the deployment.
    'release' => env('APP_RELEASE', 'local'),

    // What a seller without their own WhatsApp gets. "simulated" is the only version. Test orders always use it.
    'messenger' => env('MESSENGER_DRIVER', 'simulated'),

    // Meta's address and version, as read in its documentation on 28 December 2026.
    'whatsapp' => ['url' => 'https://graph.facebook.com/v27.0'],

    // Times shown to sellers and the quiet hours. PHP's time zone data follows Morocco's changes.
    'timezone' => 'Africa/Casablanca',
    // Customers receive no message from the first hour until the second one.
    'quiet_hours' => [21, 9],
    'max_messages_per_order' => 5,
];
