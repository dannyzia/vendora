<?php

namespace Tests\Support;

use App\Providers\AppServiceProvider;
use Botble\Setting\Supports\SettingStore;
use Composer\Autoload\ClassLoader;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use RuntimeException;
use Tests\TestCase;

abstract class BotbleTestCase extends TestCase
{
    protected function setUp(): void
    {
        $this->assertSafeTestDatabase();

        parent::setUp();

        $this->assertSafeTestDatabase();

        $plugins = [
            'ecommerce',
            'marketplace',
            'payment',
            'ads',
            'rfq',
            'auction',
            'blog',
            'faq',
            'contact',
        ];

        $this->registerPluginAutoloaders($plugins);
        $this->ensureCoreTestSchema();
        $this->activateBotblePlugins($plugins);
        $this->registerPluginProviders($plugins);

        if (class_exists(AppServiceProvider::class)) {
            $this->app->register(AppServiceProvider::class, true);
        }
    }

    /**
     * Refuse to run when the active connection is not SQLite :memory: or a local MySQL *_test database.
     */
    protected function assertSafeTestDatabase(): void
    {
        if (function_exists('app') && app()->bound('config')) {
            $connection = (string) config('database.default');
            $databaseConfig = (array) config('database.connections.'.$connection, []);
            $host = (string) ($databaseConfig['host'] ?? '');
            $port = (int) ($databaseConfig['port'] ?? 0);
            $database = (string) ($databaseConfig['database'] ?? '');
        } else {
            $connection = $this->environmentValue('DB_CONNECTION', 'sqlite');
            $host = $this->environmentValue('DB_HOST');
            $port = (int) $this->environmentValue('DB_PORT', '0');
            $database = $this->environmentValue('DB_DATABASE');
        }

        if ($connection === 'sqlite') {
            if ($database !== ':memory:') {
                throw new RuntimeException(
                    'Refusing to run tests against a non-memory SQLite database: '.$database
                );
            }

            return;
        }

        if ($connection === 'mysql') {
            if (! in_array($host, ['127.0.0.1', 'localhost'], true)) {
                throw new RuntimeException(
                    'Refusing to run tests against a non-local MySQL host: '.$host
                );
            }

            if ($port === 3307) {
                throw new RuntimeException(
                    'Refusing to run tests against the live tunnel port 3307.'
                );
            }

            if (! str_ends_with($database, '_test')) {
                throw new RuntimeException(
                    'Refusing to run tests against a MySQL database that does not end with _test: '.$database
                );
            }

            return;
        }

        throw new RuntimeException(
            'Refusing to run tests against an unsupported database connection: '.$connection
        );
    }

    protected function environmentValue(string $key, string $default = ''): string
    {
        foreach ([$_ENV, $_SERVER] as $source) {
            if (array_key_exists($key, $source) && $source[$key] !== '') {
                return (string) $source[$key];
            }
        }

        $value = getenv($key);

        return $value === false || $value === '' ? $default : (string) $value;
    }

    /**
     * Register plugin PSR-4 namespaces, helper files, and view namespaces without Composer autoload changes.
     *
     * @param  array<int, string>  $plugins
     */
    protected function registerPluginAutoloaders(array $plugins = ['ecommerce', 'marketplace', 'payment', 'ads', 'rfq', 'auction', 'blog', 'faq', 'contact']): void
    {
        $loader = new ClassLoader;

        foreach ($plugins as $plugin) {
            $pluginDirectory = platform_path('plugins/'.$plugin);
            $metadataPath = $pluginDirectory.'/plugin.json';

            if (! is_file($metadataPath)) {
                continue;
            }

            $metadata = json_decode((string) file_get_contents($metadataPath), true);
            $namespace = is_array($metadata) ? ($metadata['namespace'] ?? null) : null;
            $sourcePath = $pluginDirectory.'/src';

            if (is_string($namespace) && $namespace !== '' && is_dir($sourcePath)) {
                $loader->setPsr4($namespace, $sourcePath);
            }
        }

        $loader->register(true);

        foreach ($plugins as $plugin) {
            foreach ((array) glob(platform_path('plugins/'.$plugin.'/helpers/*.php')) as $helperFile) {
                require_once $helperFile;
            }

            $viewPath = platform_path('plugins/'.$plugin.'/resources/views');

            if (is_dir($viewPath)) {
                View::addNamespace('plugins/'.$plugin, $viewPath);
            }
        }
    }

    /**
     * Create the minimal SQLite-compatible Botble tables needed by the test harness.
     */
    protected function ensureCoreTestSchema(): void
    {
        if (! Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->longText('value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('pages')) {
            Schema::create('pages', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->longText('content')->nullable();
                $table->string('description', 400)->nullable();
                $table->string('image')->nullable();
                $table->string('template', 120)->nullable();
                $table->string('status', 60)->default('published');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('slugs')) {
            Schema::create('slugs', function (Blueprint $table): void {
                $table->id();
                $table->string('key');
                $table->unsignedBigInteger('reference_id');
                $table->string('reference_type');
                $table->string('prefix', 120)->nullable()->default('');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menus')) {
            Schema::create('menus', function (Blueprint $table): void {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 120)->unique()->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('menu_nodes')) {
            Schema::create('menu_nodes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('menu_id');
                $table->unsignedBigInteger('parent_id')->default(0);
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->string('reference_type')->nullable();
                $table->string('url', 120)->nullable();
                $table->string('icon_font', 50)->nullable();
                $table->tinyInteger('position')->unsigned()->default(0);
                $table->string('title', 120)->nullable();
                $table->string('css_class', 120)->nullable();
                $table->string('target', 20)->default('_self');
                $table->tinyInteger('has_child')->unsigned()->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('meta_boxes')) {
            Schema::create('meta_boxes', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('reference_id');
                $table->string('reference_type')->nullable();
                $table->string('meta_key')->nullable();
                $table->text('meta_value')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_products')) {
            Schema::create('ec_products', function (Blueprint $table): void {
                $table->id();
                $table->string('name')->default('');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->longText('content')->nullable();
                $table->string('image')->nullable();
                $table->text('images')->nullable();
                $table->string('sku')->nullable();
                $table->integer('order')->default(0);
                $table->integer('quantity')->default(0);
                $table->boolean('allow_checkout_when_out_of_stock')->default(false);
                $table->boolean('with_storehouse_management')->default(false);
                $table->boolean('is_featured')->default(false);
                $table->unsignedBigInteger('brand_id')->nullable();
                $table->boolean('is_variation')->default(false);
                $table->unsignedInteger('variations_count')->default(0);
                $table->tinyInteger('sale_type')->default(0);
                $table->decimal('price', 15, 2)->default(0);
                $table->decimal('sale_price', 15, 2)->nullable();
                $table->timestamp('start_date')->nullable();
                $table->timestamp('end_date')->nullable();
                $table->unsignedBigInteger('tax_id')->nullable();
                $table->integer('views')->default(0);
                $table->string('stock_status', 60)->default('in_stock');
                $table->string('barcode')->nullable();
                $table->decimal('cost_per_item', 15, 2)->nullable();
                $table->boolean('price_includes_tax')->default(false);
                $table->string('status', 60)->default('published');
                $table->string('product_type', 60)->nullable();
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('created_by_id')->nullable();
                $table->string('created_by_type')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_categories')) {
            Schema::create('ec_product_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->string('icon')->nullable();
                $table->unsignedBigInteger('parent_id')->nullable();
                $table->string('status', 60)->default('published');
                $table->integer('order')->default(0);
                $table->boolean('is_featured')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_category_product')) {
            Schema::create('ec_product_category_product', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('category_id');
            });
        }

        if (! Schema::hasTable('ec_product_collections')) {
            Schema::create('ec_product_collections', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_collection_products')) {
            Schema::create('ec_product_collection_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_id');
                $table->unsignedBigInteger('product_collection_id');
            });
        }

        if (! Schema::hasTable('ec_product_variations')) {
            Schema::create('ec_product_variations', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id')->nullable();
                $table->unsignedBigInteger('configurable_product_id');
                $table->boolean('is_default')->default(false);
            });
        }

        if (! Schema::hasTable('ec_product_views')) {
            Schema::create('ec_product_views', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('product_id');
                $table->date('date')->nullable();
                $table->integer('views')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_flash_sales')) {
            Schema::create('ec_flash_sales', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->date('end_date');
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_flash_sale_products')) {
            Schema::create('ec_flash_sale_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('flash_sale_id');
                $table->unsignedBigInteger('product_id');
                $table->decimal('price', 15, 2)->default(0);
                $table->integer('quantity')->default(0);
                $table->integer('sold')->default(0);
            });
        }

        if (! Schema::hasTable('ec_customers')) {
            Schema::create('ec_customers', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('avatar')->nullable();
                $table->string('status', 60)->default('activated');
                $table->boolean('is_vendor')->default(false);
                $table->decimal('balance', 15, 2)->default(0);
                $table->decimal('total_fee', 15, 2)->default(0);
                $table->decimal('total_revenue', 15, 2)->default(0);
                $table->dateTime('vendor_verified_at')->nullable();
                $table->dateTime('confirmed_at')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_orders')) {
            Schema::create('ec_orders', function (Blueprint $table): void {
                $table->id();
                $table->string('code')->nullable();
                $table->string('status', 60)->default('pending');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('sub_total', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->decimal('shipping_amount', 15, 2)->default(0);
                $table->decimal('discount_amount', 15, 2)->default(0);
                $table->decimal('payment_fee', 15, 2)->default(0);
                $table->string('coupon_code')->nullable();
                $table->string('shipping_method', 60)->default('default');
                $table->string('shipping_option', 120)->nullable();
                $table->string('discount_description')->nullable();
                $table->string('token', 120)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_confirmed')->default(false);
                $table->boolean('is_finished')->default(false);
                $table->unsignedBigInteger('store_id')->nullable();
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_order_product')) {
            Schema::create('ec_order_product', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('order_id');
                $table->unsignedBigInteger('product_id')->nullable();
                $table->string('product_name')->nullable();
                $table->integer('qty')->default(0);
                $table->decimal('price', 15, 2)->default(0);
                $table->decimal('tax_amount', 15, 2)->default(0);
                $table->integer('restock_quantity')->default(0)->nullable();
                $table->text('options')->nullable();
                $table->text('product_options')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('mp_stores')) {
            Schema::create('mp_stores', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('slug')->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 20)->nullable();
                $table->string('address')->nullable();
                $table->string('country', 120)->nullable();
                $table->string('state', 120)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('zip_code', 20)->nullable();
                $table->string('company')->nullable();
                $table->string('logo')->nullable();
                $table->string('logo_square')->nullable();
                $table->string('cover_image')->nullable();
                $table->text('description')->nullable();
                $table->longText('content')->nullable();
                $table->string('status', 60)->default('published');
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->boolean('is_verified')->default(false);
                $table->timestamp('verified_at')->nullable();
                $table->unsignedBigInteger('verified_by')->nullable();
                $table->boolean('vacation_mode')->default(false);
                $table->text('vacation_message')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('payments')) {
            Schema::create('payments', function (Blueprint $table): void {
                $table->id();
                $table->decimal('amount', 15, 2)->default(0);
                $table->decimal('refunded_amount', 15, 2)->default(0);
                $table->string('currency', 10)->nullable();
                $table->string('payment_channel', 60)->nullable();
                $table->string('payment_type', 60)->nullable();
                $table->string('charge_id')->nullable();
                $table->text('refund_note')->nullable();
                $table->text('metadata')->nullable();
                $table->unsignedBigInteger('user_id')->default(0);
                $table->string('status', 60)->default('pending');
                $table->unsignedBigInteger('order_id')->nullable();
                $table->timestamps();
            });
        }
    }

    /**
     * Persist the active plugin list into settings and reload Botble's setting store.
     *
     * @param  array<int, string>  $plugins
     */
    protected function activateBotblePlugins(array $plugins): void
    {
        DB::table('settings')->updateOrInsert(
            ['key' => 'activated_plugins'],
            [
                'value' => json_encode(array_values($plugins)),
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(SettingStore::class)->load(true);
    }

    /**
     * Register the service providers for the activated plugins after the test schema exists.
     *
     * @param  array<int, string>  $plugins
     */
    protected function registerPluginProviders(array $plugins): void
    {
        foreach ($plugins as $plugin) {
            $metadataPath = platform_path('plugins/'.$plugin.'/plugin.json');

            if (! is_file($metadataPath)) {
                continue;
            }

            $metadata = json_decode((string) file_get_contents($metadataPath), true);
            $provider = is_array($metadata) ? ($metadata['provider'] ?? null) : null;

            if (is_string($provider) && $provider !== '' && class_exists($provider)) {
                $this->app->register($provider);
            }
        }
    }

    /**
     * Create a synthetic customer row and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestCustomer(array $overrides = []): int
    {
        $id = DB::table('ec_customers')->insertGetId(array_merge([
            'name' => 'Test Customer '.uniqid(),
            'email' => 'customer.'.uniqid().'@example.com',
            'password' => bcrypt('secret'),
            'phone' => '01700000000',
            'status' => 'activated',
            'is_vendor' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return (int) $id;
    }

    /**
     * Create a synthetic marketplace store row for a customer and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestStore(int $customerId, array $overrides = []): int
    {
        $id = DB::table('mp_stores')->insertGetId(array_merge([
            'name' => 'Test Store '.uniqid(),
            'slug' => 'test-store-'.uniqid(),
            'email' => 'store.'.uniqid().'@example.com',
            'phone' => '01700000001',
            'status' => 'published',
            'customer_id' => $customerId,
            'is_verified' => true,
            'vacation_mode' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return (int) $id;
    }

    /**
     * Create a synthetic product category row and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestCategory(array $overrides = []): int
    {
        $id = DB::table('ec_product_categories')->insertGetId(array_merge([
            'name' => 'Test Category '.uniqid(),
            'slug' => 'test-category-'.uniqid(),
            'description' => 'Synthetic test category',
            'parent_id' => null,
            'status' => 'published',
            'order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return (int) $id;
    }

    /**
     * Create a synthetic product row and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestProduct(array $overrides = []): int
    {
        $id = DB::table('ec_products')->insertGetId(array_merge([
            'name' => 'Test Product '.uniqid(),
            'slug' => 'test-product-'.uniqid(),
            'description' => '<p>Synthetic test product</p>',
            'sku' => 'TEST-SKU-'.uniqid(),
            'price' => 100,
            'quantity' => 5,
            'stock_status' => 'in_stock',
            'with_storehouse_management' => true,
            'is_variation' => false,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return (int) $id;
    }

    /**
     * Create a synthetic CMS page row and return its id.
     *
     * @param  array<string, mixed>  $overrides
     */
    protected function createTestPage(array $overrides = []): int
    {
        $id = DB::table('pages')->insertGetId(array_merge([
            'name' => 'Test Page '.uniqid(),
            'content' => '<p>Synthetic test page content</p>',
            'description' => 'Synthetic test page',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return (int) $id;
    }
}
