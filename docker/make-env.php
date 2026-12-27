<?php

// Creates .env with its own random key and database password. Never replaces an existing one.
if (file_exists('.env')) {
    exit(".env already exists: nothing changed.\n");
}

file_put_contents('.env', strtr(file_get_contents('.env.example'), [
    "APP_KEY=\n" => 'APP_KEY=base64:'.base64_encode(random_bytes(32))."\n",
    "DB_PASSWORD=\n" => 'DB_PASSWORD='.bin2hex(random_bytes(18))."\n",
]));
echo ".env created.\n";
