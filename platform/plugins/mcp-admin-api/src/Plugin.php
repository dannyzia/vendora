<?php

namespace Botble\McpAdminApi;

use Botble\PluginManagement\Abstracts\PluginOperationAbstract;
use Botble\Setting\Facades\Setting;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Plugin extends PluginOperationAbstract
{
    public static function activate(): void
    {
        Setting::forceSet([
            'mcp_admin_api_enabled' => '1',
            'mcp_admin_api_default_dry_run' => '1',
            'mcp_admin_api_low_stock_threshold' => '5',
            'mcp_admin_api_read_rate_limit' => '60',
            'mcp_admin_api_write_rate_limit' => '15',
        ])->save();
    }

    public static function remove(): void
    {
        // Children first: an OAuth code or refresh row references its admin row.
        foreach ([
            'mcp_admin_oauth_refresh_tokens',
            'mcp_admin_oauth_codes',
            'mcp_admin_oauth_clients',
        ] as $table) {
            try {
                Schema::dropIfExists($table);
            } catch (Throwable) {
                // The database may already be gone while the plugin is removed.
            }
        }

        Schema::dropIfExists('mcp_admin_audit_logs');

        try {
            Setting::delete([
                'mcp_admin_api_enabled',
                'mcp_admin_api_default_dry_run',
                'mcp_admin_api_low_stock_threshold',
                'mcp_admin_api_read_rate_limit',
                'mcp_admin_api_write_rate_limit',
            ]);
        } catch (Throwable) {
            // The settings table may already be gone while the plugin is removed.
        }
    }
}
