<?php

return [
    'price' => 10,
    'currency' => 'USD',
    'website' => 'https://ashikul.info',
    'whatsapp' => 'https://wa.me/8801671410831',
    'whatsapp_number' => '+880 1671-410831',

    // Ashikul License Manager connection.
    'server_url' => 'https://license.ashikul.info/api/v1',
    'product_id' => 'multi-courier-bd',
    'product_secret' => '8ca874f0a9f20f315927026b76350236e1a74cd7c8f1d90ea7ba901c979da881',

    // Avoid an API request on every admin/page request.
    'validation_interval_hours' => 1,
    // Keep a previously valid license working briefly during a server/network outage.
    'offline_grace_days' => 3,
];
