<?php

return [
    'base_url' => env('ASHIKUL_LICENSE_API_URL', 'https://license.ashikul.info/api/v1'),
    'product_id' => 'bd-sms-gateway',
    'product_secret' => '3f375aee6efd478b8b256715db06d99bdd7ff4188d3b3e66ffff147bbda1ef3e',
    'timeout' => 12,
    'connect_timeout' => 5,
    'validation_interval_minutes' => 720,
    'offline_grace_hours' => 72,
];
