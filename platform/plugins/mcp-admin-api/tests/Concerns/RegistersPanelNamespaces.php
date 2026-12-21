<?php

namespace Botble\McpAdminApi\Tests\Concerns;

use Composer\Autoload\ClassLoader;

/**
 * Plugin namespaces the panel-parity endpoints use that the test kernel does
 * not boot. The plugins' source is on disk, so the namespaces are registered
 * here instead of activating the plugin providers (which would need their
 * settings, assets and admin menus).
 */
trait RegistersPanelNamespaces
{
    protected function registerPanelNamespaces(): void
    {
        $loader = new ClassLoader;

        foreach ([
            'Botble\\AuditLog\\' => 'plugins/audit-log/src',
            'Botble\\Backup\\' => 'plugins/backup/src',
            'Botble\\Shippo\\' => 'plugins/shippo/src',
            'Botble\\PayPal\\' => 'plugins/paypal/src',
            'Botble\\PayPalPayout\\' => 'plugins/paypal-payout/src',
            'Botble\\SimpleSlider\\' => 'plugins/simple-slider/src',
            'Botble\\Translation\\' => 'plugins/translation/src',
            'Botble\\LanguageAdvanced\\' => 'plugins/language-advanced/src',
            'Botble\\Rfq\\' => 'plugins/rfq/src',
            'FriendsOfBotble\\RequestQuote\\' => 'plugins/fob-request-quote/src',
        ] as $namespace => $path) {
            $loader->setPsr4($namespace, platform_path($path));
        }

        $loader->register(true);
    }
}
