<?php

return [
    // "simulated" is the only version that exists today. Test orders always use it.
    'messenger' => env('MESSENGER_DRIVER', 'simulated'),
    'courier' => env('COURIER_DRIVER', 'simulated'),

    // Signed orders older than this are refused.
    'signature_seconds' => 300,
    // How long the seller waits for the test order before we explain what to check.
    'store_check_seconds' => 120,
    'no_reply_hours' => 3,

    // Ready-made automations. The rules are copied to the seller's automation when chosen.
    'automations' => [
        'confirm_ship' => [
            ['when' => 'received', 'then' => ['ask_confirmation']],
            ['when' => 'confirmed', 'then' => ['create_parcel']],
        ],
        'confirm_remind' => [
            ['when' => 'received', 'then' => ['ask_confirmation']],
            ['when' => 'no_reply', 'then' => ['send_reminder', 'mark_to_call']],
        ],
        'confirm_only' => [
            ['when' => 'received', 'then' => ['ask_confirmation']],
        ],
    ],
];
