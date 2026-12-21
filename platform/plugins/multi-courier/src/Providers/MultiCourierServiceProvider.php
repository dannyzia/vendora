<?php

namespace Ashikul\MultiCourier\Providers;

use Botble\Base\Facades\Assets;
use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\URL;
use Ashikul\MultiCourier\Support\Config;
use Ashikul\MultiCourier\Services\LicenseService;
use Ashikul\MultiCourier\Services\InstallationHeartbeatService;
use Ashikul\MultiCourier\Services\RemoteCommandService;
use Ashikul\MultiCourier\Services\AutoSyncService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class MultiCourierServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->app->register(HookServiceProvider::class);
        $this->app->singleton(InstallationHeartbeatService::class);
        $this->app->singleton(RemoteCommandService::class);
        $this->app->singleton(AutoSyncService::class);
    }

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/multi-courier')
            ->loadAndPublishConfigurations(['permissions', 'licenses'])
            ->loadAndPublishViews()
            ->loadMigrations()
            ->loadRoutes(['web']);

        $this->publishes([
            __DIR__ . '/../../public' => public_path('vendor/core/plugins/multi-courier'),
        ], 'multi-courier-assets');

        // Keep the versioned admin asset in sync even when Botble does not republish plugin assets during an update.
        try {
            foreach (['js/admin.js', 'js/tracking.js', 'css/tracking.css'] as $asset) {
                $source = __DIR__ . '/../../public/' . $asset;
                $destination = public_path('vendor/core/plugins/multi-courier/' . $asset);
                File::ensureDirectoryExists(dirname($destination));
                if (! File::exists($destination) || md5_file($source) !== md5_file($destination)) {
                    File::copy($source, $destination);
                }
            }
        } catch (\Throwable) {
            // Asset publishing can still be completed manually on read-only deployments.
        }

        add_action(DASHBOARD_ACTION_REGISTER_SCRIPTS, function (): void {
            Assets::addScriptsDirectly(['vendor/core/plugins/multi-courier/js/admin.js?v=331']);
        }, 120, 0);

        $injectTrackingAssets = function ($html = '') {
            if (request()->is('*/admin/*') || request()->is(trim(\Botble\Base\Facades\BaseHelper::getAdminPrefix(), '/') . '/*')) {
                return $html;
            }

            $payload = [
                'endpoint' => route('multi-courier.public-tracking'),
                'csrf' => csrf_token(),
            ];

            $assets = '<link rel="stylesheet" href="' . asset('vendor/core/plugins/multi-courier/css/tracking.css?v=331') . '">'
                . '<script>window.MultiCourierTracking=' . json_encode($payload, JSON_UNESCAPED_SLASHES) . ';</script>'
                . '<script defer src="' . asset('vendor/core/plugins/multi-courier/js/tracking.js?v=331') . '"></script>';

            return (string) $html . $assets;
        };

        if (defined('THEME_FRONT_FOOTER')) {
            add_filter(constant('THEME_FRONT_FOOTER'), $injectTrackingAssets, 120, 1);
        } else {
            add_filter('theme_front_footer', $injectTrackingAssets, 120, 1);
        }

        $this->app->booted(function (): void {
            try {
                $schedule = $this->app->make(Schedule::class);
                $schedule->call(fn () => $this->app->make(AutoSyncService::class)->runIfDue())
                    ->everyFiveMinutes()
                    ->withoutOverlapping()
                    ->name('multi-courier-auto-status-sync');
            } catch (\Throwable) {
                // Request-termination fallback below still keeps status sync working.
            }
        });

        $this->app->terminating(function (): void {
            $this->app->make(InstallationHeartbeatService::class)->sendIfDue();

            try {
                $this->app->make(AutoSyncService::class)->runIfDue();
            } catch (\Throwable) {
                // Never break the storefront/admin response because a courier API is unavailable.
            }
        });

        DashboardMenu::default()->beforeRetrieving(function (): void {
            DashboardMenu::make()->registerItem([
                'id' => 'cms-plugins-multi-courier',
                'priority' => 73,
                'name' => 'Multi Courier BD',
                'icon' => 'ti ti-truck-delivery',
                'url' => route('multi-courier.dashboard'),
                'permissions' => ['multi-courier.index'],
            ]);

            $priority = 1;
            foreach ([
                'steadfast' => ['Steadfast', 'ti ti-package'],
                'pathao' => ['Pathao', 'ti ti-route'],
                'carrybee' => ['Carrybee', 'ti ti-truck'],
                'paperfly' => ['Paperfly', 'ti ti-package-export'],
                'redx' => ['RedX', 'ti ti-truck-delivery'],
            ] as $section => [$name, $icon]) {
                if (! Config::userEnabled($section)) {
                    continue;
                }

                DashboardMenu::make()->registerItem([
                    'id' => 'cms-plugins-multi-courier-' . $section,
                    'priority' => $priority++,
                    'parent_id' => 'cms-plugins-multi-courier',
                    'name' => $name,
                    'icon' => $icon,
                    'url' => route('multi-courier.page', ['section' => $section]),
                    'permissions' => ['multi-courier.settings'],
                ]);
            }


            DashboardMenu::make()->registerItem([
                'id' => 'cms-plugins-multi-courier-bd-courier',
                'priority' => 80,
                'parent_id' => 'cms-plugins-multi-courier',
                'name' => 'BD Courier',
                'icon' => 'ti ti-shield-search',
                'url' => route('multi-courier.page', ['section' => 'bd-courier']),
                'permissions' => ['multi-courier.index'],
            ]);

            DashboardMenu::make()->registerItem([
                'id' => 'cms-plugins-multi-courier-settings',
                'priority' => 90,
                'parent_id' => 'cms-plugins-multi-courier',
                'name' => 'Setting (API)',
                'icon' => 'ti ti-settings',
                'url' => route('multi-courier.page', ['section' => 'settings']),
                'permissions' => ['multi-courier.settings'],
            ]);

            DashboardMenu::make()->registerItem([
                'id' => 'cms-plugins-multi-courier-license',
                'priority' => 99,
                'parent_id' => 'cms-plugins-multi-courier',
                'name' => 'License',
                'icon' => 'ti ti-key',
                'url' => route('multi-courier.license'),
                'permissions' => ['multi-courier.index'],
            ]);
        });
    }
}
