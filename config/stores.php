<?php

use App\Stores\Types\ByHand;
use App\Stores\Types\CsvFile;
use App\Stores\Types\CustomSite;
use App\Stores\Types\DemoStore;

return [
    // One line per type of store: see docs/add-a-store.md. The word on the left is saved with each connection, so never change it.
    'types' => [
        'custom_site' => CustomSite::class,
        'csv_file' => CsvFile::class,
        'by_hand' => ByHand::class,
        'demo_store' => DemoStore::class,
    ],

    // Signed requests older than this are refused.
    'signature_seconds' => 300,
    // How long the seller waits for the test order before we explain what to check.
    'check_seconds' => 120,
    // Largest request a store may send.
    'max_bytes' => 262_144,

    // Minutes before each new try to send a status: about 24 hours in all.
    'send_again_after' => [1, 5, 15, 60, 180, 420, 780],
    // Statuses are never sent to a private address, except to a site running on the developer's PC.
    'private_addresses' => env('APP_ENV') === 'local',

    'csv' => ['kilobytes' => 2048, 'rows' => 1000],
];
