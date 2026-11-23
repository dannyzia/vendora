<?php

namespace Botble\McpAdminApi\Providers;

use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\McpAdminApi\Commands\MintAdminTokenCommand;
use Botble\McpAdminApi\Http\Middleware\EnsureAdminAbility;
use Botble\McpAdminApi\Http\Middleware\EnsureAdminPermission;
use Botble\McpAdminApi\Http\Middleware\EnsureSystemAbility;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class McpAdminApiServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../config/general.php',
            'plugins.mcp-admin-api.general'
        );

        // this project's published config/auth.php has no sanctum guard, and the
        // plugin must not edit application configuration to add one.
        if (! config('auth.guards.sanctum')) {
            config([
                'auth.guards.sanctum' => [
                    'driver' => 'sanctum',
                    'provider' => null,
                ],
            ]);
        }

        $this->app->singleton(AuditLogger::class);
        $this->app->singleton(IdempotencyService::class);
    }

    public function boot(): void
    {
        if (! is_plugin_active('ecommerce')) {
            return;
        }

        if (! config('plugins.mcp-admin-api.general.enabled', true)) {
            return;
        }

        $this->setNamespace('plugins/mcp-admin-api')->loadMigrations();

        $this->registerRateLimiters();
        $this->registerMiddlewareAliases();
        $this->keepApiReachableDuringMaintenance();

        // Load our own route file. It never joins Laravel's "api" middleware group,
        // so vendor/botble/api's ApiEnabledMiddleware 503 cannot affect this surface.
        $this->loadRoutes(['api']);

        if ($this->app->runningInConsole()) {
            $this->commands([MintAdminTokenCommand::class]);
        }
    }

    protected function registerMiddlewareAliases(): void
    {
        $router = $this->app['router'];

        $router->aliasMiddleware('mcp.admin.ability', EnsureAdminAbility::class);
        $router->aliasMiddleware('mcp.admin.permission', EnsureAdminPermission::class);
        $router->aliasMiddleware('mcp.admin.system', EnsureSystemAbility::class);
    }

    /**
     * Maintenance mode must never be able to lock the admin API out: while the
     * application is down for maintenance these paths still reach the router, so a
     * mcp:system token can always call /system/maintenance/disable.
     */
    protected function keepApiReachableDuringMaintenance(): void
    {
        $middleware = \Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance::class;

        if (! class_exists($middleware)) {
            return;
        }

        $paths = (array) config('plugins.mcp-admin-api.general.system.maintenance_except', []);

        if ($paths !== []) {
            $middleware::except($paths);
        }
    }

    protected function registerRateLimiters(): void
    {
        RateLimiter::for('mcp-admin-read', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-admin-api.general.rate_limits.read_per_minute', 60);

            return Limit::perMinute($perMinute)->by(
                'mcp-admin-read:'.($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });

        RateLimiter::for('mcp-admin-write', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-admin-api.general.rate_limits.write_per_minute', 15);

            return Limit::perMinute($perMinute)->by(
                'mcp-admin-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });
    }
}
