<?php

namespace Botble\McpVendorApi\Tests;

use Botble\Ecommerce\Enums\CustomerStatusEnum;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\Product;
use Botble\Marketplace\Models\Store;
use Botble\Marketplace\Models\SubscriptionPlan;
use Botble\Marketplace\Models\Vendor;
use Botble\Marketplace\Models\VendorInfo;
use Botble\Marketplace\Models\VendorSubscription;
use Botble\Marketplace\Providers\MarketplaceServiceProvider;
use Botble\McpVendorApi\Providers\McpVendorApiServiceProvider;
use Botble\McpVendorApi\Tests\Concerns\CreatesVendorSchema;
use Botble\Setting\Facades\Setting;
use Botble\Setting\Supports\SettingStore;
use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

abstract class TestCase extends BaseTestCase
{
    use CreatesVendorSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerPluginAutoloaders();
        $this->createVendorSchema();
        $this->runOAuthMigrations();
        $this->activatePlugins();
        // The self-service page renders inside the marketplace vendor dashboard layout, so
        // the marketplace provider (facade binding, helper, view paths) has to be booted
        // here just as it is in the application.
        $this->app->register(MarketplaceServiceProvider::class);
        $this->app->register(McpVendorApiServiceProvider::class);

        config([
            // The marketplace config is merged by its own provider, which is not booted
            // in these tests; the helper that reads the prefix needs it present.
            'plugins.marketplace.general.prefix' => 'marketplace_',
            'plugins.marketplace.general.vendor_panel_dir' => 'vendor',
            // The customer guard is registered by the ecommerce provider, also absent here.
            'auth.guards.customer' => ['driver' => 'session', 'provider' => 'vendors'],
            'auth.providers.vendors' => ['driver' => 'eloquent', 'model' => Vendor::class],
        ]);

        $this->registerSelfServiceStubRoutes();
    }

    /**
     * Run the plugin's real OAuth migrations so the test schema cannot drift from
     * what production will have. The in-memory SQLite database is fresh per test.
     */
    protected function runOAuthMigrations(): void
    {
        foreach ((array) glob(platform_path('plugins/mcp-vendor-api/database/migrations/*.php')) as $file) {
            $migration = require $file;

            if (is_object($migration) && method_exists($migration, 'up')) {
                $migration->up();
            }
        }
    }

    /**
     * RedirectIfNotCustomer sends guests to the storefront login route, which only the
     * theme registers. A stub keeps the redirect assertion meaningful.
     *
     * The vendor dashboard chrome links to the customer dashboard, logout and the vendor
     * dashboard, all registered by plugins the harness does not boot, so they are stubbed
     * for the same reason: the page renders inside that chrome.
     */
    protected function registerSelfServiceStubRoutes(): void
    {
        $stubs = [
            'customer.login' => '__testing/customer-login',
            'customer.overview' => '__testing/customer-overview',
            'customer.logout' => '__testing/customer-logout',
            'marketplace.vendor.dashboard' => '__testing/vendor-dashboard',
            // Order emails render a tracking link through this storefront route.
            'public.orders.tracking' => '__testing/orders/tracking',
            // The same email payload links to the abandoned-checkout recovery page.
            'public.checkout.recover' => '__testing/checkout/recover',
            'public.product.review' => '__testing/product/review',
        ];

        foreach ($stubs as $name => $uri) {
            if (Route::has($name)) {
                continue;
            }

            Route::get($uri, static fn (): string => $name)->name($name);
        }

        Route::getRoutes()->refreshNameLookups();
        Route::getRoutes()->refreshActionLookups();
    }

    /**
     * Switch the marketplace into subscription mode, which is what turns subscription
     * enforcement on in VendorAccessPolicy.
     */
    protected function enableSubscriptionMode(): void
    {
        Setting::set('marketplace_mode', 'subscription')->save();
        Setting::set('marketplace_subscription_grace_period_days', 0)->save();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makePlan(array $overrides = []): SubscriptionPlan
    {
        return SubscriptionPlan::query()->create(array_merge([
            'name' => 'Basic '.uniqid(),
            'description' => 'Test plan',
            'price' => 10,
            'duration_value' => 1,
            'duration_unit' => 'month',
            'options' => [],
            'is_default' => false,
            'order' => 0,
            'status' => 'published',
        ], $overrides));
    }

    /**
     * Saving through the model matters: the provisioning hooks listen for model events,
     * exactly as the admin approval, payment callback and renewal paths emit them.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function makeSubscription(Vendor $vendor, array $overrides = []): VendorSubscription
    {
        $plan = $this->makePlan();

        return VendorSubscription::query()->create(array_merge([
            'customer_id' => $vendor->getKey(),
            'subscription_plan_id' => $plan->getKey(),
            'plan_data' => $plan->toSnapshot(),
            'amount' => 10,
            'sub_total' => 10,
            'tax_amount' => 0,
            'tax_rate' => 0,
            'currency' => 'USD',
            'status' => 'active',
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addMonth(),
            'auto_renew' => false,
        ], $overrides));
    }

    /**
     * Sanctum checks the configured session guards before the bearer token, so a test
     * that has just used actingAs() would authenticate the API call as the session user
     * and never exercise the token. Drop the session guards before asserting on tokens.
     */
    protected function forgetAuthSession(): void
    {
        $this->app['auth']->forgetGuards();
    }

    protected function deactivateVendor(Vendor $vendor): void
    {
        $vendor->fill(['status' => CustomerStatusEnum::LOCKED])->save();
    }

    protected function registerPluginAutoloaders(): void
    {
        $loader = new ClassLoader;

        $loader->setPsr4('Botble\\Ecommerce\\', platform_path('plugins/ecommerce/src'));
        $loader->setPsr4('Botble\\Marketplace\\', platform_path('plugins/marketplace/src'));
        $loader->setPsr4('Botble\\Payment\\', platform_path('plugins/payment/src'));
        $loader->setPsr4('Botble\\McpVendorApi\\', platform_path('plugins/mcp-vendor-api/src'));
        // The Shippo panel controller resolves the plugin's own service, so its
        // classes and helpers have to be loadable here too.
        $loader->setPsr4('Botble\\Shippo\\', platform_path('plugins/shippo/src'));

        $loader->register(true);

        // Botble's ecommerce helpers (get_ecommerce_setting, format_price, …) live
        // in plain function files that the app normally loads at boot.
        foreach ((array) glob(platform_path('plugins/ecommerce/helpers/*.php')) as $helperFile) {
            require_once $helperFile;
        }

        // OrderHelper::sendOrderEmail() renders the payment method name through the
        // payment plugin helper, so the order lifecycle tests need it loaded too.
        // The Shippo panel controller reads the plugin's shipping method constant.
        foreach ((array) glob(platform_path('plugins/shippo/helpers/*.php')) as $helperFile) {
            require_once $helperFile;
        }

        foreach ((array) glob(platform_path('plugins/payment/helpers/*.php')) as $helperFile) {
            require_once $helperFile;
        }

        foreach (['ecommerce', 'marketplace'] as $plugin) {
            $viewPath = platform_path('plugins/'.$plugin.'/resources/views');

            if (! is_dir($viewPath)) {
                continue;
            }

            View::addNamespace('plugins/'.$plugin, $viewPath);
        }
    }

    protected function activatePlugins(): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'activated_plugins'],
            [
                'value' => json_encode(['ecommerce', 'marketplace', 'shippo', 'mcp-vendor-api']),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(SettingStore::class)->load(true);
    }

    /**
     * @param  array<string, mixed>  $storeOverrides
     * @return array{0: Vendor, 1: Store}
     */
    protected function makeVendor(array $storeOverrides = [], float $balance = 1000): array
    {
        $customerId = DB::table('ec_customers')->insertGetId([
            'name' => 'Vendor '.uniqid(),
            'email' => 'vendor'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'phone' => '01700000000',
            'status' => 'activated',
            'is_vendor' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $storeId = DB::table('mp_stores')->insertGetId(array_merge([
            'name' => 'Store '.uniqid(),
            'slug' => 'store-'.uniqid(),
            'email' => 'store'.uniqid().'@example.com',
            'phone' => '01700000001',
            'status' => 'published',
            'customer_id' => $customerId,
            'vacation_mode' => false,
            'is_verified' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $storeOverrides));

        // Create through the model so its `creating` hook computes a valid
        // balance signature; a plain insert would make later balance updates fail
        // with the marketplace signature guard.
        VendorInfo::query()->create([
            'customer_id' => $customerId,
            'balance' => $balance,
            'total_fee' => 0,
            'total_revenue' => $balance,
            'payout_payment_method' => 'bank_transfer',
            'bank_info' => ['number' => 'SECRET-ACCOUNT'],
        ]);

        /** @var Vendor $vendor */
        $vendor = Vendor::query()->findOrFail($customerId);

        return [$vendor, $vendor->store()->firstOrFail()];
    }

    protected function makeCustomer(): Customer
    {
        $id = DB::table('ec_customers')->insertGetId([
            'name' => 'Customer',
            'email' => 'customer'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'status' => 'activated',
            'is_vendor' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Customer::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeProduct(Store $store, array $overrides = []): Product
    {
        $id = DB::table('ec_products')->insertGetId(array_merge([
            'name' => 'Test product',
            'description' => '<p>Hello</p>',
            'sku' => 'SKU-'.uniqid(),
            'price' => 100,
            'quantity' => 5,
            'stock_status' => 'in_stock',
            'with_storehouse_management' => true,
            'is_variation' => false,
            'status' => 'published',
            'store_id' => $store->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return Product::query()->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeOrder(Store $store, array $overrides = []): int
    {
        return DB::table('ec_orders')->insertGetId(array_merge([
            'code' => 'ORD-'.uniqid(),
            'status' => 'pending',
            'user_id' => 0,
            'amount' => 150,
            'sub_total' => 150,
            'is_confirmed' => false,
            'is_finished' => false,
            'store_id' => $store->getKey(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    protected function tokenFor(Vendor|Customer $vendor, array $abilities = ['vendor:read']): string
    {
        return $vendor->createToken('vendor-mcp', $abilities, null)->plainTextToken;
    }

    /**
     * @return string[]
     */
    protected function allAbilities(): array
    {
        return array_values((array) config('plugins.mcp-vendor-api.general.abilities'));
    }

    protected function authHeaders(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ];
    }
}
