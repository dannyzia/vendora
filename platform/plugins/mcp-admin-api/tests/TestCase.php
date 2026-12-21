<?php

namespace Botble\McpAdminApi\Tests;

use Botble\ACL\Models\User;
use Botble\Ecommerce\Models\Customer;
use Botble\Ecommerce\Models\Product;
use Botble\McpAdminApi\Providers\McpAdminApiServiceProvider;
use Botble\McpAdminApi\Tests\Concerns\CreatesApiSchema;
use Botble\Setting\Supports\SettingStore;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Composer\Autoload\ClassLoader;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;

abstract class TestCase extends BaseTestCase
{
    use CreatesApiSchema;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerPluginAutoloaders();
        $this->createApiSchema();
        $this->registerSqliteFunctions();
        $this->activatePlugins();
        $this->app->register(McpAdminApiServiceProvider::class);

        // Order emails link to the storefront order-tracking route, which only the
        // active theme registers. Botble leaves the route name lookup stale after
        // the routes are loaded, so it is refreshed after adding the stub.
        if (! Route::has('public.orders.tracking')) {
            Route::get('orders/tracking', static fn (): string => '')->name('public.orders.tracking');
            Route::getRoutes()->refreshNameLookups();
            Route::getRoutes()->refreshActionLookups();
        }
    }

    /**
     * The marketplace report widgets group by MySQL's DATE_FORMAT(). Production is
     * MySQL (AD-3) and the suite is SQLite, so the same function is registered
     * here. The formats these queries use are all MySQL/PHP-compatible tokens.
     */
    protected function registerSqliteFunctions(): void
    {
        $pdo = DB::connection()->getPdo();

        if ($pdo->getAttribute(\PDO::ATTR_DRIVER_NAME) !== 'sqlite') {
            return;
        }

        $pdo->sqliteCreateFunction('date_format', static function ($value, $format): ?string {
            if ($value === null) {
                return null;
            }

            $phpFormat = strtr((string) $format, [
                '%d' => 'd',
                '%e' => 'j',
                '%b' => 'M',
                '%M' => 'F',
                '%m' => 'm',
                '%Y' => 'Y',
                '%y' => 'y',
                '%H' => 'H',
                '%h' => 'h',
                '%i' => 'i',
            ]);

            return Carbon::parse((string) $value)->format($phpFormat);
        }, 2);
    }

    protected function registerPluginAutoloaders(): void
    {
        $loader = new ClassLoader;

        $loader->setPsr4('Botble\\Ecommerce\\', platform_path('plugins/ecommerce/src'));
        $loader->setPsr4('Botble\\Marketplace\\', platform_path('plugins/marketplace/src'));
        $loader->setPsr4('Botble\\Payment\\', platform_path('plugins/payment/src'));
        $loader->setPsr4('Botble\\McpAdminApi\\', platform_path('plugins/mcp-admin-api/src'));
        // Workstream D5 reads the contact form fields through their own model and enum.
        $loader->setPsr4('Botble\\Contact\\', platform_path('plugins/contact/src'));
        $loader->setPsr4('Botble\\Language\\', platform_path('plugins/language/src'));

        $loader->register(true);

        // Botble's order helpers (get_ecommerce_setting, format_price, …) live in
        // plain function files that the app normally loads at boot. The payment
        // helpers are needed too: refunds ask get_payment_is_support_refund_online()
        // whether a gateway has to be charged through the panel.
        foreach (['ecommerce', 'payment'] as $helperPlugin) {
            foreach ((array) glob(platform_path('plugins/'.$helperPlugin.'/helpers/*.php')) as $helperFile) {
                require_once $helperFile;
            }
        }

        // The ecommerce order helpers render plugin views; the view namespace is
        // normally registered by the plugin's service provider at boot.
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
                // payment: without it Order::payment() returns an empty model and no
                // payment or refund path can be exercised at all.
                'value' => json_encode(['ecommerce', 'payment', 'marketplace', 'mcp-admin-api']),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        // Order status helpers render and send emails through the ecommerce views.
        // The suite disables those templates so a status change stays a data change.
        foreach (['plugins_ecommerce_customer_cancel_order_status',
            'plugins_ecommerce_order_cancellation_to_admin_status',
            'plugins_ecommerce_admin_cancel_order_status',
            'plugins_ecommerce_order_confirm_status',
            'plugins_ecommerce_order_confirm_payment_status',
            'plugins_ecommerce_customer_new_order_status',
            'plugins_ecommerce_admin_new_order_status',
        ] as $settingKey) {
            DB::table('settings')->updateOrInsert(
                ['key' => $settingKey],
                ['value' => '0', 'created_at' => now(), 'updated_at' => now()]
            );
        }

        app(SettingStore::class)->load(true);
    }

    protected function makeAdmin(bool $superUser = false, array $permissions = []): User
    {
        $id = DB::table('users')->insertGetId([
            'username' => 'admin'.uniqid(),
            'email' => 'admin'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'first_name' => 'Admin',
            'last_name' => 'User',
            'super_user' => $superUser,
            'permissions' => json_encode($permissions),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    protected function makeCustomer(): Customer
    {
        $id = DB::table('ec_customers')->insertGetId([
            'name' => 'Customer',
            'email' => 'customer'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'phone' => '01700000000',
            'status' => 'activated',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Customer::query()->findOrFail($id);
    }

    protected function makeProduct(array $overrides = []): Product
    {
        $id = DB::table('ec_products')->insertGetId(array_merge([
            'name' => 'Test product',
            'description' => '<p>Hello <strong>world</strong></p>',
            'sku' => 'SKU-'.uniqid(),
            'price' => 100,
            'sale_price' => null,
            'sale_type' => 0,
            'quantity' => 5,
            'stock_status' => 'in_stock',
            'with_storehouse_management' => true,
            'allow_checkout_when_out_of_stock' => false,
            'is_variation' => false,
            'status' => 'published',
            'cost_per_item' => 12.34,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return Product::query()->findOrFail($id);
    }

    protected function tokenFor(User|Customer $user, array $abilities = ['mcp:read'], ?CarbonInterface $expiresAt = null): string
    {
        return $user->createToken('mcp-admin', $abilities, $expiresAt)->plainTextToken;
    }

    protected function authHeaders(string $token): array
    {
        return [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ];
    }
}
