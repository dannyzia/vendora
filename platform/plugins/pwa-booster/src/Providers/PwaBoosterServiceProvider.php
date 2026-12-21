<?php

namespace Botble\PwaBooster\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\DashboardMenuItem;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\PwaBooster\Http\Middleware\InjectPwaScript;
use Illuminate\Support\ServiceProvider;

class PwaBoosterServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function boot(): void
    {
        $this->setNamespace('plugins/pwa-booster')
            ->loadRoutes(['web']);

        // Register the Blade namespace used by the offline fallback route.
        $this->loadViewsFrom(base_path('platform/plugins/pwa-booster/resources/views'), 'plugins/pwa-booster');

        // Inject the registration/install script into storefront HTML only.
        // Keep this isolated so a middleware registration issue cannot break boot.
        try {
            $this->app['router']->pushMiddlewareToGroup('web', InjectPwaScript::class);
        } catch (\Throwable $e) {
            report($e);
        }

        // Make the settings screen discoverable from the Botble admin sidebar.
        // Use the documented menu API and avoid registering a permission that
        // would hide the item on installations where no custom permission exists.
        try {
            DashboardMenu::default()->beforeRetrieving(function () {
                DashboardMenu::make()->registerItem(
                    DashboardMenuItem::make()
                        ->id('cms-plugins-pwa-booster')
                        ->priority(85)
                        ->name('PWA Booster')
                        ->icon('ti ti-device-mobile')
                        ->url(url('/admin/pwa-booster/settings'))
                );
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
