<?php

namespace Botble\McpAdminApi\Providers;

use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\McpAdminApi\Commands\MintAdminTokenCommand;
use Botble\McpAdminApi\Http\Middleware\EnsureAdminAbility;
use Botble\McpAdminApi\Http\Middleware\EnsureAdminPermission;
use Botble\McpAdminApi\Http\Middleware\EnsureSystemAbility;
use Botble\McpAdminApi\Http\Middleware\McpBearerChallenge;
use Botble\McpAdminApi\OAuth\OAuthException;
use Botble\McpAdminApi\Services\AuditLogger;
use Botble\McpAdminApi\Services\IdempotencyService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\JsonResponse;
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

        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'mcp-admin-api');
        $this->renderConnectorErrors();

        // Load our own route files. They never join Laravel's "api" middleware
        // group, so vendor/botble/api's ApiEnabledMiddleware 503 cannot affect this
        // surface. The oauth file carries the remote-connector authorization server.
        $this->loadRoutes(['api', 'oauth']);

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
        $middleware = PreventRequestsDuringMaintenance::class;

        if (! class_exists($middleware)) {
            return;
        }

        $paths = (array) config('plugins.mcp-admin-api.general.system.maintenance_except', []);

        if ($paths !== []) {
            $middleware::except($paths);
        }
    }

    /**
     * OAuth errors raised outside a controller still answer with the RFC 6749 body
     * instead of a 500. A failed token check on the MCP endpoint answers with the
     * 401 challenge an OAuth connector needs, so an expired access token starts a
     * fresh sign-in instead of killing the connection.
     */
    protected function renderConnectorErrors(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);

        if (! method_exists($handler, 'renderable')) {
            return;
        }

        $handler->renderable(
            fn (OAuthException $exception): JsonResponse => $exception->response()
        );

        $handler->renderable(
            function (AuthenticationException $exception, Request $request): ?JsonResponse {
                if (! $request->is('api/v1/admin-mcp/mcp')) {
                    return null;
                }

                return McpBearerChallenge::challenge();
            }
        );
    }

    protected function registerRateLimiters(): void
    {
        // Dynamic client registration is anonymous, so it is capped per address.
        RateLimiter::for('mcp-admin-oauth-register', function (Request $request): Limit {
            $perHour = (int) config('plugins.mcp-admin-api.general.oauth.registration.per_hour', 20);

            return Limit::perHour($perHour)->by('mcp-admin-oauth-register:'.$request->ip());
        });

        RateLimiter::for('mcp-admin-oauth-token', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-admin-api.general.rate_limits.oauth_token_per_minute', 60);

            return Limit::perMinute($perMinute)->by(
                'mcp-admin-oauth-token:'.$request->ip().':'.$request->input('client_id', '')
            );
        });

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
