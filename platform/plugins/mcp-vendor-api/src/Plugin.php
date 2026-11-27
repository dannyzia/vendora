<?php

namespace Botble\McpVendorApi;

use Botble\Base\Facades\DashboardMenu;
use Botble\PluginManagement\Abstracts\PluginOperationAbstract;
use Botble\Setting\Facades\Setting;
use Illuminate\Support\Facades\Schema;
use Throwable;

class Plugin extends PluginOperationAbstract
{
    public static function activate(): void
    {
        Setting::forceSet([
            'mcp_vendor_api_enabled' => '1',
            'mcp_vendor_api_read_rate_limit' => '60',
            'mcp_vendor_api_write_rate_limit' => '15',
        ])->save();

        DashboardMenu::clearCaches();
    }

    public static function remove(): void
    {
        // Children first: a foreign key from a code or refresh row to its vendor
        // would otherwise block dropping the parent table on MySQL.
        foreach ([
            'mcp_oauth_refresh_tokens',
            'mcp_oauth_codes',
            'mcp_oauth_clients',
            'mcp_oauth_preregistered_clients',
        ] as $table) {
            try {
                Schema::dropIfExists($table);
            } catch (Throwable) {
                // The database may already be gone while the plugin is removed.
            }
        }

        try {
            Setting::delete([
                'mcp_vendor_api_enabled',
                'mcp_vendor_api_read_rate_limit',
                'mcp_vendor_api_write_rate_limit',
            ]);
        } catch (Throwable) {
            // The settings table may already be gone while the plugin is removed.
        }

        DashboardMenu::clearCaches();
    }
}
