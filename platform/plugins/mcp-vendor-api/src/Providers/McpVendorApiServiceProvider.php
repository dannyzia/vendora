<?php

namespace Botble\McpVendorApi\Providers;

use Botble\Base\Facades\DashboardMenu;
use Botble\Base\Supports\ServiceProvider;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\McpVendorApi\Commands\MintVendorTokenCommand;
use Botble\McpVendorApi\Commands\PruneOAuthClientsCommand;
use Botble\McpVendorApi\Commands\SyncVendorTokensCommand;
use Botble\McpVendorApi\Http\Middleware\EnsureVendorAbility;
use Botble\McpVendorApi\Http\Middleware\EnsureVendorSanctumStore;
use Botble\McpVendorApi\Http\Middleware\McpBearerChallenge;
use Botble\McpVendorApi\OAuth\OAuthException;
use Botble\McpVendorApi\Services\VendorMcpAccessSync;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

class McpVendorApiServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__.'/../../config/general.php',
            'plugins.mcp-vendor-api.general'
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
    }

    public function boot(): void
    {
        if (! is_plugin_active('ecommerce') || ! is_plugin_active('marketplace')) {
            return;
        }

        if (! config('plugins.mcp-vendor-api.general.enabled', true)) {
            return;
        }

        // OAuth client, code and refresh-token tables ship with the plugin.
        $this->setNamespace('plugins/mcp-vendor-api')->loadMigrations();

        $this->loadViewsFrom(__DIR__.'/../../resources/views', 'mcp-vendor-api');
        $this->registerRateLimiters();
        $this->registerMiddlewareAliases();
        $this->renderOAuthErrors();

        // Load our own route files. The API routes never join Laravel's "api" middleware
        // group, so vendor/botble/api's ApiEnabledMiddleware 503 cannot affect this
        // surface; the vendored web routes carry their own session/CSRF stack.
        $this->loadRoutes(['api', 'web', 'oauth']);

        if (config('plugins.mcp-vendor-api.general.self_service.enabled', true)) {
            $this->registerVendorDashboardMenu();
        }

        $this->registerLifecycleHooks();

        if ($this->app->runningInConsole()) {
            $this->commands([
                MintVendorTokenCommand::class,
                PruneOAuthClientsCommand::class,
                SyncVendorTokensCommand::class,
            ]);
        }
    }

    protected function registerVendorDashboardMenu(): void
    {
        DashboardMenu::for('vendor')->beforeRetrieving(function (): void {
            DashboardMenu::make()
                ->registerItem([
                    'id' => 'mcp-vendor-api.vendor.index',
                    'priority' => 9,
                    'name' => 'MCP',
                    'url' => fn () => route('mcp-vendor-api.vendor.index'),
                    'icon' => 'ti ti-plug',
                ]);
        });
    }

    /**
     * Provisioning and revocation follow the vendor's own state, so no one has to run a
     * command after a payment, a renewal, an expiry, a cancellation or a block.
     *
     * Only relevant status changes are acted on: a vendor editing their profile or a
     * store editing its address must not mint or drop credentials.
     */
    protected function registerLifecycleHooks(): void
    {
        VendorSubscription::saved(function (VendorSubscription $subscription): void {
            if (! $subscription->wasRecentlyCreated && ! $subscription->wasChanged('status')) {
                return;
            }

            $this->syncVendor($subscription->customer_id);
        });

        VendorSubscription::deleted(function (VendorSubscription $subscription): void {
            $this->syncVendor($subscription->customer_id);
        });

        Store::saved(function (Store $store): void {
            if (! $store->wasRecentlyCreated && ! $store->wasChanged(['status', 'customer_id'])) {
                return;
            }

            $previousOwner = $store->getOriginal('customer_id');

            $this->syncVendor($store->customer_id);

            if ($previousOwner !== null && (int) $previousOwner !== (int) $store->customer_id) {
                $this->syncVendor($previousOwner);
            }
        });

        Store::deleted(function (Store $store): void {
            $this->syncVendor($store->customer_id);
        });

        Vendor::saved(function (Vendor $vendor): void {
            if (! $vendor->wasRecentlyCreated && ! $vendor->wasChanged('status')) {
                return;
            }

            app(VendorMcpAccessSync::class)->sync($vendor);
        });
    }

    protected function syncVendor(mixed $vendorId): void
    {
        if ($vendorId === null) {
            return;
        }

        $vendor = Vendor::query()->find($vendorId);

        if ($vendor) {
            app(VendorMcpAccessSync::class)->sync($vendor);
        }
    }

    /**
     * An OAuth error raised outside a controller still has to answer with the RFC
     * 6749 body instead of a 500, exactly as the token and registration endpoints do.
     */
    protected function renderOAuthErrors(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);

        if (! method_exists($handler, 'renderable')) {
            return;
        }

        $handler->renderable(
            fn (OAuthException $exception): JsonResponse => $exception->response()
        );

        // A failed token check on the MCP endpoint answers with the 401 challenge
        // an OAuth connector needs, so an expired access token starts a fresh
        // sign-in instead of killing the connection.
        $handler->renderable(
            function (AuthenticationException $exception, Request $request): ?JsonResponse {
                if (! $request->is('api/v1/vendor-mcp')) {
                    return null;
                }

                return McpBearerChallenge::challenge();
            }
        );
    }

    protected function registerMiddlewareAliases(): void
    {
        $router = $this->app['router'];

        $router->aliasMiddleware('vendor-mcp.store', EnsureVendorSanctumStore::class);
        $router->aliasMiddleware('vendor-mcp.ability', EnsureVendorAbility::class);
    }

    protected function registerRateLimiters(): void
    {
        RateLimiter::for('vendor-mcp-read', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-vendor-api.general.rate_limits.read_per_minute', 60);

            return Limit::perMinute($perMinute)->by(
                'vendor-mcp-read:'.($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });

        RateLimiter::for('vendor-mcp-write', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-vendor-api.general.rate_limits.write_per_minute', 15);

            return Limit::perMinute($perMinute)->by(
                'vendor-mcp-write:'.($request->user()?->getAuthIdentifier() ?? $request->ip())
            );
        });

        // Dynamic client registration is anonymous, so it is capped per address.
        RateLimiter::for('vendor-mcp-oauth-register', function (Request $request): Limit {
            $perHour = (int) config('plugins.mcp-vendor-api.general.oauth.registration.per_hour', 20);

            return Limit::perHour($perHour)->by('vendor-mcp-oauth-register:'.$request->ip());
        });

        RateLimiter::for('vendor-mcp-oauth-token', function (Request $request): Limit {
            $perMinute = (int) config('plugins.mcp-vendor-api.general.rate_limits.oauth_token_per_minute', 60);

            return Limit::perMinute($perMinute)->by(
                'vendor-mcp-oauth-token:'.$request->ip().':'.$request->input('client_id', '')
            );
        });
    }
}
