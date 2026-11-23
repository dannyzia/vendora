<?php

return [
    'enabled' => true,

    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 50,
    ],

    'idempotency' => [
        'ttl_hours' => 24,
    ],

    'rate_limits' => [
        'read_per_minute' => 60,
        'write_per_minute' => 15,
    ],

    'default_dry_run' => true,

    'inventory' => [
        'low_stock_threshold' => 5,
    ],

    'audit' => [
        'enabled' => true,
    ],

    'abilities' => [
        'read' => 'mcp:read',
        'write' => 'mcp:write',
        'delete' => 'mcp:delete',
        // Reserved for Phase 3 (system-level operations); mintable but unused today.
        'system' => 'mcp:system',
    ],

    'resources' => [
        'max_per_page' => 100,
    ],

    'untrusted_note_max_length' => 500,

    'price_change' => [
        'max_drop_percent' => 50,
    ],

    'system' => [
        // The plugin can never deactivate itself through the API: without it the
        // whole admin surface disappears.
        'self_plugin_alias' => 'mcp-admin-api',
        // Reachable during maintenance mode so the API can always switch it off.
        'maintenance_except' => ['api/v1/admin-mcp', 'api/v1/admin-mcp/*'],
        'max_page_size' => 200,
    ],

    // Settings prefixes per logical group. "general" means every key that does
    // not belong to one of the other groups.
    'settings' => [
        'groups' => [
            'admin_appearance' => ['admin_appearance_'],
            'ecommerce' => ['ecommerce_', 'plugins_ecommerce_'],
            'marketplace' => ['marketplace_', 'plugins_marketplace_'],
            'email' => ['email_', 'plugins_email_'],
            'media' => ['media_'],
            'permalink' => ['permalink_'],
            'payments' => ['payment_', 'plugins_payment_'],
            'sms' => ['sms_', 'plugins_fob_sms_gateway_', 'fob_sms_gateway_'],
            'whatsapp' => ['whatsapp_', 'plugins_whatsapp_'],
            'floating_buttons' => ['floating_buttons_', 'plugins_fob_floating_buttons_'],
            'captcha' => ['captcha_', 'plugins_captcha_'],
            'social_login' => ['social_login_', 'plugins_social_login_'],
            'cookie_consent' => ['cookie_consent_', 'plugins_cookie_consent_'],
            'white_label' => ['white_label_', 'plugins_fob_white_label_'],
            'analytics' => ['analytics_', 'plugins_analytics_'],
            'shippo' => ['shippo_', 'plugins_shippo_'],
            'google_merchant_feed' => ['google_merchant_feed_', 'plugins_google_merchant_feed_'],
            'languages' => ['language_', 'plugins_language_'],
            'cache' => ['cache_', 'plugin_cache_'],
            'others' => ['plugins_'],
        ],
        // Extra Botble permissions a write needs, per group. "general" falls back
        // to settings.index only when no flag is listed here.
        'group_permissions' => [
            'general' => 'settings.options',
            'email' => 'settings.email',
            'media' => 'settings.media',
            'admin_appearance' => 'settings.admin-appearance',
            'cache' => 'settings.cache',
            'others' => 'settings.others',
        ],
        // Theme custom code keys, canonical Botble names first.
        'custom_code' => [
            'custom_css' => 'theme.custom-css',
            'custom_header_js' => 'theme.custom-js',
            'custom_body_js' => 'theme.custom-js',
            'custom_footer_js' => 'theme.custom-js',
            'custom_html' => 'theme.custom-html',
        ],
        'maintenance_permission' => 'core.system',
    ],

    'media' => [
        // Upper bound for a single uploaded file, including a remote fetch.
        'max_upload_mb' => 10,
        'max_remote_mb' => 10,
        'allowed_remote_mime_types' => [
            'image/jpeg',
            'image/png',
            'image/gif',
            'image/webp',
            'image/svg+xml',
            'application/pdf',
            'video/mp4',
            'audio/mpeg',
        ],
    ],
];
