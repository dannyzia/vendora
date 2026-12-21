<?php

return [
    'settings_prefix' => 'bd_sms_',
    'default_gateway' => 'bulksmsbd',
    'supported_gateways' => ['bulksmsbd', 'alpha', 'greenweb', 'mimsms', 'generic'],
    'phone_regex' => '/^8801[3-9]\d{8}$/',
    'otp' => [
        'length' => 6,
        'ttl' => 300,
        'max_attempts' => 5,
        'resend_cooldown' => 60,
        'requests_per_phone_hour' => 5,
        'requests_per_ip_hour' => 20,
    ],
];
