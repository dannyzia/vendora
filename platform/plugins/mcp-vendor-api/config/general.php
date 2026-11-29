<?php

return [
    'enabled' => true,

    'pagination' => [
        'default_per_page' => 20,
        'max_per_page' => 50,
    ],

    'rate_limits' => [
        'read_per_minute' => 60,
        'write_per_minute' => 15,
        'oauth_token_per_minute' => 60,
    ],

    'inventory' => [
        'low_stock_threshold' => 5,
    ],

    /*
     * Scoped Sanctum abilities. Every route accepts the base ability
     * (vendor:read / vendor:write) or the ability for its own scope, so a token
     * can be narrowed to products, orders, inventory or payouts only.
     */
    'abilities' => [
        'read' => 'vendor:read',
        'write' => 'vendor:write',
        'products' => 'vendor:products',
        'orders' => 'vendor:orders',
        'inventory' => 'vendor:inventory',
        'payouts' => 'vendor:payouts',
    ],

    /*
     * OAuth 2.1 authorization server for connector-style MCP clients (Claude,
     * ChatGPT, native clients). PKCE S256 only. Every ability above may be granted,
     * but only the read scope is automatic: the rest are opt-in on the consent screen.
     */
    'oauth' => [
        'enabled' => true,

        // Canonical protected resource. null means this installation's vendor API URL.
        'resource' => null,

        // Issuer in the discovery document. null means the site root.
        'issuer' => null,

        // Access tokens are short-lived; a refresh token rotates on every use.
        'access_token_ttl' => 3600,
        'refresh_token_ttl' => 2592000,
        'code_ttl' => 60,

        // Consent always grants the read scope; these may be ticked by the vendor.
        // vendor:write and vendor:payouts are included, so a connector can run the
        // whole store — but only when the vendor ticks them. A client cannot widen
        // its own access: ScopePolicy grants nothing that was not ticked here.
        'default_scope' => 'vendor:read',
        'consent_scopes' => [
            'vendor:products',
            'vendor:inventory',
            'vendor:orders',
            'vendor:write',
            'vendor:payouts',
        ],

        /*
         * Redirect URIs a registered client may use. `*` is a wildcard suffix; a
         * loopback entry (http://localhost, http://127.0.0.1, http://[::1]) accepts
         * any port and any path, which is how native MCP clients listen.
         */
        'redirect_allowlist' => [
            'https://claude.ai/api/mcp/auth_callback',
            'https://claude.com/api/mcp/auth_callback',
            'https://chatgpt.com/connector/oauth/*',
            'https://chatgpt.com/connector_platform_oauth_redirect',
            'https://oauth-redirect.googleusercontent.com/r/*',
            'https://oauth-redirect.googleusercontent.com/a/*',
            'http://localhost',
            'http://127.0.0.1',
            'http://[::1]',
        ],

        'registration' => [
            'enabled' => true,
            'per_hour' => 20,
            'max_clients_per_ip' => 20,
            'max_redirect_uris' => 5,

            // An unconsented client is deleted after this many days.
            'unused_client_days' => 30,
        ],
    ],

    /*
     * Token lifecycle. Tokens are provisioned and revoked from the vendor's own state
     * (subscription activation, expiry, cancellation, store blocking, vendor
     * deactivation) by the model hooks in the service provider. No SSH is involved.
     */
    'automation' => [
        // Mint a token as soon as a vendor is allowed (subscription active / store live).
        'auto_provision' => true,

        // Revoke every token when the vendor loses access.
        'revoke_on_suspension' => true,

        // In subscription/hybrid mode, require a live subscription. Commission mode has
        // no subscription to check and is never gated.
        'require_active_subscription' => true,

        'token_name' => 'vendor-mcp',

        // Scopes a provisioned token receives. null means every scope in `abilities`.
        'token_abilities' => null,

        // 0 = the token never expires on its own; access is controlled by revocation.
        'token_expires_days' => 0,
    ],

    /*
     * The browser page a vendor uses to copy the MCP setup, generate a token and revoke
     * one. Disabled means only the API and artisan command remain.
     */
    'self_service' => [
        'enabled' => true,
        'path' => 'vendor/mcp',
    ],

    /*
     * Store columns a vendor may change about their own store. Status, ownership
     * and verification columns are deliberately absent: only an administrator
     * can publish, block or verify a store.
     */
    'store' => [
        'editable_fields' => [
            'name',
            'description',
            'content',
            'email',
            'phone',
            'address',
            'country',
            'state',
            'city',
            'zip_code',
            'company',
            'logo',
            'logo_square',
            'cover_image',
            'vacation_mode',
            'vacation_message',
        ],
    ],

    'products' => [
        'max_images' => 20,
    ],

    'withdrawals' => [
        'require_confirmation' => true,
    ],
];
