<?php
namespace Ashikul\MultiCourier;

use Botble\PluginManagement\Abstracts\PluginOperationAbstract;

class Plugin extends PluginOperationAbstract
{
    public static function activate(): void
    {
        // Migrations are loaded by the service provider and executed by Botble on activation.
    }

    public static function deactivate(): void
    {
    }

    public static function remove(): void
    {
        // Preserve shipment history and settings on uninstall to avoid accidental data loss.
    }
}
