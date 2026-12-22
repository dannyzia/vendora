<?php

namespace Tests\Feature\Theme;

use App\Services\StorefrontShelfService;
use Botble\Ecommerce\Models\FlashSale;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Ecommerce\Models\ProductCollection;
use Botble\Marketplace\Models\Store;
use Botble\Shortcode\Compilers\ShortcodeCompiler;
use Botble\Shortcode\Facades\Shortcode;
use Botble\Slug\Models\Slug;
use Botble\Theme\Facades\Theme;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use ReflectionMethod;
use ReflectionProperty;
use Tests\Support\BotbleTestCase;
use Tests\Support\ThemeRenderHelper;

class ShugomallShelvesTest extends BotbleTestCase
{
    private function setUpShelves(): void
    {
        ThemeRenderHelper::activateTheme('shugomall');
        Theme::uses('shugomall');

        $basePath = platform_path('themes/shugomall');

        require $basePath.'/config.php';
        require $basePath.'/functions/functions.php';
        require $basePath.'/functions/theme-options.php';
        require $basePath.'/functions/shortcodes.php';

        $this->ensureSqliteFixtureTables();
        $this->registerStubRoutes();
        $this->registerSlugableRelations();

        Cache::flush();
    }

    private function ensureSqliteFixtureTables(): void
    {
        if (! Schema::hasTable('ec_currencies')) {
            Schema::create('ec_currencies', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 120);
                $table->string('symbol', 10);
                $table->boolean('is_prefix_symbol')->default(true);
                $table->integer('order')->default(0);
                $table->integer('decimals')->default(2);
                $table->string('number_format_style', 20)->default('western');
                $table->boolean('space_between_price_and_currency')->default(false);
                $table->boolean('is_default')->default(false);
                $table->double('exchange_rate')->default(1);
                $table->timestamps();
            });
        }

        if (DB::table('ec_currencies')->count() === 0) {
            DB::table('ec_currencies')->insert([
                'title' => 'USD',
                'symbol' => '$',
                'is_prefix_symbol' => true,
                'order' => 0,
                'decimals' => 2,
                'number_format_style' => 'western',
                'space_between_price_and_currency' => false,
                'is_default' => true,
                'exchange_rate' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! Schema::hasTable('ec_product_labels')) {
            Schema::create('ec_product_labels', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('color', 120)->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_product_label_products')) {
            Schema::create('ec_product_label_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('product_label_id');
                $table->unsignedBigInteger('product_id');
            });
        }

        if (! Schema::hasTable('ec_taxes')) {
            Schema::create('ec_taxes', function (Blueprint $table): void {
                $table->id();
                $table->string('title')->nullable();
                $table->float('percentage', 8, 6)->nullable();
                $table->integer('priority')->nullable();
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_tax_products')) {
            Schema::create('ec_tax_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('tax_id')->index();
                $table->unsignedBigInteger('product_id')->index();
            });
        }

        if (! Schema::hasTable('ec_discounts')) {
            Schema::create('ec_discounts', function (Blueprint $table): void {
                $table->id();
                $table->string('title', 120)->nullable();
                $table->string('code', 20)->nullable();
                $table->dateTime('start_date')->nullable();
                $table->dateTime('end_date')->nullable();
                $table->integer('quantity')->nullable();
                $table->integer('total_used')->unsigned()->default(0);
                $table->double('value')->nullable();
                $table->string('type', 60)->default('coupon')->nullable();
                $table->boolean('can_use_with_promotion')->default(false);
                $table->string('discount_on', 20)->nullable();
                $table->integer('product_quantity')->nullable();
                $table->string('type_option', 100)->default('amount');
                $table->string('target', 100)->default('all-orders');
                $table->decimal('min_order_price', 15)->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('ec_discount_products')) {
            Schema::create('ec_discount_products', function (Blueprint $table): void {
                $table->unsignedBigInteger('discount_id');
                $table->unsignedBigInteger('product_id');
            });
        }

        if (Schema::hasTable('ec_product_categories') && ! Schema::hasColumn('ec_product_categories', 'icon_image')) {
            Schema::table('ec_product_categories', function (Blueprint $table): void {
                $table->string('icon_image')->nullable();
            });
        }
    }

    private function registerSlugableRelations(): void
    {
        $slugRelation = function ($model) {
            return $model->morphOne(Slug::class, 'reference')->select([
                'id',
                'key',
                'reference_type',
                'reference_id',
                'prefix',
            ]);
        };

        foreach ([
            Product::class,
            ProductCategory::class,
            ProductCollection::class,
            Store::class,
        ] as $modelClass) {
            $modelClass::resolveRelationUsing('slugable', $slugRelation);
        }
    }

    private function registerStubRoutes(): void
    {
        if (! Route::has('public.products')) {
            Route::get('products', fn () => '')->name('public.products');
        }

        if (! Route::has('public.cart.add-to-cart')) {
            Route::post('cart/add-to-cart', fn () => '')->name('public.cart.add-to-cart');
        }

        if (! Route::has('public.wishlist.add')) {
            Route::post('wishlist/{productId}', fn () => '')->name('public.wishlist.add');
        }

        app('router')->getRoutes()->refreshNameLookups();
    }

    private function createPublishedProduct(array $overrides = []): int
    {
        return $this->createTestProduct(array_merge([
            'name' => 'Shelf Product '.uniqid(),
            'image' => 'products/synthetic.jpg',
            'price' => 100,
            'quantity' => 5,
            'with_storehouse_management' => true,
            'stock_status' => 'in_stock',
            'is_variation' => false,
            'is_featured' => false,
            'status' => 'published',
            'store_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    public function test_featured_deal_of_day_new_arrivals_and_season_shelves_render_provenance_and_hide_empty(): void
    {
        $this->setUpShelves();

        $customerId = $this->createTestCustomer();
        $publishedStoreId = $this->createTestStore($customerId, ['status' => 'published']);
        $blockedStoreId = $this->createTestStore($this->createTestCustomer(), ['status' => 'blocked']);

        $featuredGood = $this->createPublishedProduct([
            'name' => 'Featured Good',
            'is_featured' => 1,
            'store_id' => $publishedStoreId,
        ]);
        $blockedStoreProduct = $this->createPublishedProduct([
            'name' => 'Blocked Store Product',
            'is_featured' => 1,
            'store_id' => $blockedStoreId,
        ]);
        $outOfStockProduct = $this->createPublishedProduct([
            'name' => 'Out Of Stock Product',
            'is_featured' => 1,
            'quantity' => 0,
            'with_storehouse_management' => true,
        ]);
        $zeroPriceProduct = $this->createPublishedProduct([
            'name' => 'Zero Price Product',
            'is_featured' => 1,
            'price' => 0,
        ]);
        $emptyImageProduct = $this->createPublishedProduct([
            'name' => 'Empty Image Product',
            'is_featured' => 1,
            'image' => '',
        ]);

        $flashSaleId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Deal Flash Sale',
            'end_date' => Carbon::today('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $dealGood = $this->createPublishedProduct(['name' => 'Deal Good']);
        $dealSecond = $this->createPublishedProduct(['name' => 'Deal Second']);
        $dealBlocked = $this->createPublishedProduct([
            'name' => 'Deal Blocked',
            'store_id' => $blockedStoreId,
        ]);

        DB::table('ec_flash_sale_products')->insert([
            ['flash_sale_id' => $flashSaleId, 'product_id' => $dealGood, 'price' => 60, 'quantity' => 10, 'sold' => 1],
            ['flash_sale_id' => $flashSaleId, 'product_id' => $dealSecond, 'price' => 60, 'quantity' => 10, 'sold' => 1],
            ['flash_sale_id' => $flashSaleId, 'product_id' => $dealBlocked, 'price' => 60, 'quantity' => 10, 'sold' => 1],
        ]);

        $newRecent = $this->createPublishedProduct([
            'name' => 'New Recent',
            'created_at' => now()->subDays(2),
        ]);
        $newStale = $this->createPublishedProduct([
            'name' => 'New Stale',
            'created_at' => now()->subDays(30),
        ]);

        $collectionId = DB::table('ec_product_collections')->insertGetId([
            'name' => 'Season Collection',
            'slug' => 'season-collection',
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $seasonGood = $this->createPublishedProduct(['name' => 'Season Good']);
        DB::table('ec_product_collection_products')->insert([
            'product_id' => $seasonGood,
            'product_collection_id' => $collectionId,
        ]);

        $featuredHtml = (string) Shortcode::compile('[sg-shelf key="featured" min_items="1"]', true);
        $this->assertStringContainsString('sg-shelf', $featuredHtml);
        $this->assertStringContainsString('sg-shelf__provenance', $featuredHtml);
        $this->assertStringContainsString('Featured Good', $featuredHtml);
        $this->assertStringNotContainsString('Blocked Store Product', $featuredHtml);
        $this->assertStringNotContainsString('Out Of Stock Product', $featuredHtml);
        $this->assertStringNotContainsString('Zero Price Product', $featuredHtml);
        $this->assertStringNotContainsString('Empty Image Product', $featuredHtml);

        $dealHtml = (string) Shortcode::compile('[sg-shelf key="deal_of_day" min_items="1"]', true);
        $this->assertStringContainsString('sg-shelf', $dealHtml);
        $this->assertStringContainsString('sg-shelf__provenance', $dealHtml);
        $this->assertStringContainsString('Deal Good', $dealHtml);
        $this->assertStringNotContainsString('Deal Blocked', $dealHtml);

        $newHtml = (string) Shortcode::compile('[sg-shelf key="new_arrivals" min_items="1"]', true);
        $this->assertStringContainsString('sg-shelf', $newHtml);
        $this->assertStringContainsString('sg-shelf__provenance', $newHtml);
        $this->assertStringContainsString('New Recent', $newHtml);
        $this->assertStringNotContainsString('New Stale', $newHtml);

        $seasonHtml = (string) Shortcode::compile(
            '[sg-shelf key="season" collection_id="'.$collectionId.'" title="Season Special" provenance="Curated collection" min_items="1"]',
            true
        );
        $this->assertStringContainsString('sg-shelf', $seasonHtml);
        $this->assertStringContainsString('sg-shelf__provenance', $seasonHtml);
        $this->assertStringContainsString('Season Good', $seasonHtml);

        $hiddenByMin = (string) Shortcode::compile('[sg-shelf key="featured" min_items="5"]', true);
        $this->assertSame('', $hiddenByMin);

        $seasonNoProvenance = (string) Shortcode::compile(
            '[sg-shelf key="season" collection_id="'.$collectionId.'" title="Season Special" provenance="" min_items="1"]',
            true
        );
        $this->assertSame('', $seasonNoProvenance);

        $this->assertNotSame(0, $featuredGood);
        $this->assertNotSame(0, $newRecent);
        $this->assertNotSame(0, $blockedStoreProduct);
        $this->assertNotSame(0, $dealGood);
        $this->assertNotSame(0, $seasonGood);
        $this->assertNotNull(Product::query()->find($newStale));
    }

    public function test_trendy_queries_7_day_product_views_without_all_time_fallback(): void
    {
        $this->setUpShelves();

        $productOld = $this->createPublishedProduct(['name' => 'Old Views Product']);
        $productNew = $this->createPublishedProduct(['name' => 'New Views Product']);

        DB::table('ec_product_views')->insert([
            'product_id' => $productOld,
            'date' => Carbon::today('Asia/Dhaka')->subDays(10)->toDateString(),
            'views' => 500,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(StorefrontShelfService::class);

        $result = $service->resolve('trendy');
        $this->assertTrue($result['products']->isEmpty(), 'Trendy must not fall back to all-time views.');
        $this->assertSame('', (string) Shortcode::compile('[sg-shelf key="trendy" min_items="1"]', true));

        Cache::flush();

        DB::table('ec_product_views')->insert([
            ['product_id' => $productOld, 'date' => Carbon::today('Asia/Dhaka')->subDays(1)->toDateString(), 'views' => 10, 'created_at' => now(), 'updated_at' => now()],
            ['product_id' => $productNew, 'date' => Carbon::today('Asia/Dhaka')->subDays(1)->toDateString(), 'views' => 50, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $result = $service->resolve('trendy');
        $ids = $result['products']->pluck('id')->all();

        $this->assertSame($productNew, $ids[0] ?? null, 'Trendy must order by 7-day SUM(views) DESC.');
        $this->assertContains($productOld, $ids);

        $cacheKey = 'sg:shelf:trendy:ids:'.min(30, max(1, 12) * 2);
        $this->assertTrue(Cache::has($cacheKey), 'Trendy shelf IDs must be cached under sg:shelf:trendy:ids:*.');
        $this->assertSame($ids, array_map('intval', Cache::get($cacheKey)));
        $this->assertNotSame(0, $productNew);
    }

    public function test_best_sellers_rolls_up_variations_and_excludes_canceled_and_refunded_orders(): void
    {
        $this->setUpShelves();

        $parentA = $this->createPublishedProduct(['name' => 'Parent A']);
        $variationA1 = $this->createTestProduct([
            'name' => 'Variation A1',
            'image' => 'products/a1.jpg',
            'price' => 100,
            'quantity' => 5,
            'with_storehouse_management' => true,
            'stock_status' => 'in_stock',
            'is_variation' => true,
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_product_variations')->insert([
            'product_id' => $variationA1,
            'configurable_product_id' => $parentA,
            'is_default' => 1,
        ]);

        $simpleB = $this->createPublishedProduct(['name' => 'Simple B']);

        $makeOrder = function (string $status, bool $finished, int $daysAgo, array $items, ?string $paymentStatus = null) {
            $orderId = DB::table('ec_orders')->insertGetId([
                'code' => 'ORD-'.uniqid(),
                'status' => $status,
                'is_finished' => $finished ? 1 : 0,
                'created_at' => now()->subDays($daysAgo),
                'updated_at' => now()->subDays($daysAgo),
            ]);

            foreach ($items as [$productId, $qty]) {
                DB::table('ec_order_product')->insert([
                    'order_id' => $orderId,
                    'product_id' => $productId,
                    'product_name' => 'Synthetic',
                    'qty' => $qty,
                    'price' => 100,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($paymentStatus !== null) {
                DB::table('payments')->insert([
                    'amount' => 100,
                    'status' => $paymentStatus,
                    'order_id' => $orderId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $orderId;
        };

        $makeOrder('completed', true, 3, [[$variationA1, 10]]);
        $makeOrder('completed', true, 4, [[$simpleB, 3]]);

        $makeOrder('canceled', true, 3, [[$simpleB, 100]]);
        $makeOrder('returned', true, 3, [[$simpleB, 100]]);
        $makeOrder('partial_returned', true, 3, [[$simpleB, 100]]);
        $makeOrder('completed', false, 3, [[$simpleB, 100]]);
        $makeOrder('completed', true, 45, [[$simpleB, 100]]);
        $makeOrder('completed', true, 2, [[$simpleB, 100]], 'refunded');
        $makeOrder('completed', true, 2, [[$simpleB, 100]], 'failed');
        $makeOrder('completed', true, 2, [[$simpleB, 100]], 'fraud');

        Cache::flush();

        $service = app(StorefrontShelfService::class);
        $result = $service->resolve('best_sellers');
        $ids = $result['products']->pluck('id')->all();

        $this->assertSame($parentA, $ids[0] ?? null, 'Best sellers must roll up variation sales to parent product A first.');
        $this->assertContains($simpleB, $ids);
        $this->assertNotContains($variationA1, $ids, 'Variation row must never be returned.');
        $this->assertLessThan(array_search($simpleB, $ids, true), array_search($parentA, $ids, true), 'Parent A must rank above B.');
        $this->assertCount(2, $ids, 'Excluded orders must not add extra products.');
    }

    public function test_strikethrough_renders_only_for_dated_flash_sale_or_sale_type_1_using_price_with_taxes_never_original_price(): void
    {
        $this->setUpShelves();

        $service = app(StorefrontShelfService::class);

        // Prepare the active FlashSale fixture before any price accessor caches the available sales list.
        $flashProductId = $this->createPublishedProduct([
            'name' => 'Flash Sale Product',
            'price' => 100,
            'sale_price' => null,
            'sale_type' => 0,
        ]);

        $flashSaleId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Active Flash Sale',
            'end_date' => Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $flashSaleId,
            'product_id' => $flashProductId,
            'price' => 60,
            'quantity' => 10,
            'sold' => 2,
        ]);

        // Case (a): undated sale_type 0.
        $undatedId = $this->createPublishedProduct([
            'name' => 'Undated Sale',
            'price' => 100,
            'sale_price' => 80,
            'sale_type' => 0,
            'start_date' => null,
            'end_date' => null,
        ]);
        $undated = Product::query()->findOrFail($undatedId);
        $this->assertFalse($service->hasDatedSale($undated));
        $undatedHtml = (string) Theme::partial('sg.product-card', ['product' => $undated]);
        $this->assertStringNotContainsString('<del', $undatedHtml);

        // Case (b): expired sale_type 1.
        $expiredId = $this->createPublishedProduct([
            'name' => 'Expired Sale',
            'price' => 100,
            'sale_price' => 80,
            'sale_type' => 1,
            'start_date' => now()->subDays(5),
            'end_date' => now()->subDay(),
        ]);
        $expired = Product::query()->findOrFail($expiredId);
        $this->assertFalse($service->hasDatedSale($expired));
        $expiredHtml = (string) Theme::partial('sg.product-card', ['product' => $expired]);
        $this->assertStringNotContainsString('<del', $expiredHtml);

        // Case (c): active dated sale_type 1.
        $datedId = $this->createPublishedProduct([
            'name' => 'Dated Sale',
            'price' => 100,
            'sale_price' => 75,
            'sale_type' => 1,
            'start_date' => now()->subDay(),
            'end_date' => now()->addDay(),
        ]);
        $dated = Product::query()->findOrFail($datedId);
        $this->assertTrue($service->hasDatedSale($dated));
        $datedHtml = (string) Theme::partial('sg.product-card', ['product' => $dated]);
        $this->assertStringContainsString('<del class="sg-product-card__price-before">', $datedHtml);
        $this->assertStringContainsString(format_price($dated->price_with_taxes), $datedHtml);
        $this->assertStringContainsString(format_price($dated->front_sale_price_with_taxes), $datedHtml);

        // Case (d): active FlashSale.
        $flashSale = FlashSale::query()->with('products')->findOrFail($flashSaleId);
        $flashProduct = Product::query()->findOrFail($flashProductId);
        $this->assertTrue($service->hasDatedSale($flashProduct, $flashSale));

        $flashHtml = (string) Theme::partial('sg.product-card', [
            'product' => $flashProduct,
            'flashSale' => $flashSale,
        ]);

        $this->assertStringContainsString('<del class="sg-product-card__price-before">', $flashHtml);
        $this->assertStringContainsString(format_price($flashProduct->price_with_taxes), $flashHtml);
        $this->assertSame(60.0, (float) $flashProduct->front_sale_price_with_taxes);
        $this->assertNotSame(
            format_price($flashProduct->original_price),
            format_price($flashProduct->price_with_taxes),
            'Flash sale must not use $product->original_price for the strikethrough.'
        );
    }

    public function test_deal_of_day_queries_published_flash_sales_in_dhaka_timezone_and_ignores_shortcode_cache(): void
    {
        $this->setUpShelves();

        $product = $this->createPublishedProduct(['name' => 'Deal Product']);

        $expiredId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Expired Sale',
            'end_date' => Carbon::yesterday('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $draftId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Draft Sale',
            'end_date' => Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $soldOutId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Sold Out Sale',
            'end_date' => Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $validId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Valid Sale',
            'end_date' => Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_flash_sale_products')->insert([
            ['flash_sale_id' => $expiredId, 'product_id' => $product, 'price' => 60, 'quantity' => 10, 'sold' => 1],
            ['flash_sale_id' => $draftId, 'product_id' => $product, 'price' => 60, 'quantity' => 10, 'sold' => 1],
            ['flash_sale_id' => $soldOutId, 'product_id' => $product, 'price' => 60, 'quantity' => 10, 'sold' => 10],
            ['flash_sale_id' => $validId, 'product_id' => $product, 'price' => 60, 'quantity' => 10, 'sold' => 2],
        ]);

        $service = app(StorefrontShelfService::class);
        $data = $service->resolveDealOfDay(1, 4);

        $this->assertNotNull($data['flash_sale']);
        $this->assertSame('Valid Sale', (string) $data['flash_sale']->name);
        $this->assertSame('Asia/Dhaka', $data['ends_at']->timezoneName);
        $this->assertSame('23:59:59', $data['ends_at']->format('H:i:s'));
        $this->assertCount(1, $data['products']);

        $html = (string) Shortcode::compile('[sg-shelf key="deal_of_day" min_items="1"]', true);
        $this->assertStringContainsString('sg-countdown', $html);
        $this->assertStringContainsString('data-sg-server-now', $html);
        $this->assertStringContainsString('data-sg-ends-at', $html);
        $this->assertStringContainsString('aria-live="off"', $html);

        $property = new ReflectionProperty(ShortcodeCompiler::class, 'ignoredCaches');
        $property->setAccessible(true);
        $ignored = (array) $property->getValue();

        $this->assertContains('sg-lead-stage', $ignored);
        $this->assertContains('sg-shelf', $ignored);

        $method = new ReflectionMethod(ShortcodeCompiler::class, 'shouldIgnoreCache');
        $method->setAccessible(true);
        $compiler = app(ShortcodeCompiler::class);

        $this->assertTrue($method->invoke($compiler, 'sg-lead-stage'));
        $this->assertTrue($method->invoke($compiler, 'sg-shelf'));
    }

    public function test_sponsored_shelf_shortcode_returns_empty_at_launch(): void
    {
        $this->setUpShelves();

        $this->createPublishedProduct(['name' => 'Featured For Sponsored', 'is_featured' => 1]);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $data = app(StorefrontShelfService::class)->resolve('sponsored');
        $queryCount = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertTrue($data['products']->isEmpty());
        $this->assertSame(0, $queryCount);

        $html = (string) Shortcode::compile(
            '[sg-shelf key="sponsored" title="Sponsored" provenance="Sponsored" min_items="1"]',
            true
        );
        $this->assertSame('', $html);
    }

    public function test_lead_stage_and_top_categories_fall_back_cleanly(): void
    {
        $this->setUpShelves();

        $product = $this->createPublishedProduct(['name' => 'Lead Product']);

        $flashSaleId = DB::table('ec_flash_sales')->insertGetId([
            'name' => 'Lead Flash Sale',
            'end_date' => Carbon::tomorrow('Asia/Dhaka')->toDateString(),
            'status' => 'published',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $flashSaleId,
            'product_id' => $product,
            'price' => 60,
            'quantity' => 10,
            'sold' => 1,
        ]);

        $splitHtml = (string) Shortcode::compile('[sg-lead-stage title="Campaign Title"][/sg-lead-stage]', true);
        $this->assertStringContainsString('sg-lead-stage--split', $splitHtml);
        $this->assertStringContainsString('Campaign Title', $splitHtml);
        $this->assertStringContainsString('Lead Product', $splitHtml);

        DB::table('ec_flash_sale_products')->delete();

        $campaignOnlyHtml = (string) Shortcode::compile('[sg-lead-stage title="Campaign Only"][/sg-lead-stage]', true);
        $this->assertStringContainsString('sg-lead-stage--single', $campaignOnlyHtml);
        $this->assertStringContainsString('Campaign Only', $campaignOnlyHtml);

        DB::table('ec_flash_sale_products')->insert([
            'flash_sale_id' => $flashSaleId,
            'product_id' => $product,
            'price' => 60,
            'quantity' => 10,
            'sold' => 1,
        ]);

        $dealOnlyHtml = (string) Shortcode::compile('[sg-lead-stage][/sg-lead-stage]', true);
        $this->assertStringContainsString('sg-lead-stage--single', $dealOnlyHtml);
        $this->assertStringContainsString('Lead Product', $dealOnlyHtml);

        // Top Categories fixtures.
        $cat1 = $this->createTestCategory([
            'name' => 'Category Image',
            'icon_image' => 'categories/synthetic.png',
            'icon' => null,
            'parent_id' => null,
            'status' => 'published',
        ]);
        $cat2 = $this->createTestCategory([
            'name' => 'Category Icon',
            'icon_image' => null,
            'icon' => 'ti ti-home',
            'parent_id' => null,
            'status' => 'published',
        ]);
        $cat3 = $this->createTestCategory([
            'name' => 'Category Invalid Icon',
            'icon_image' => null,
            'icon' => 'icon-legacy',
            'parent_id' => null,
            'status' => 'published',
        ]);
        $emptyTopCategory = $this->createTestCategory([
            'name' => 'Empty Top Category',
            'parent_id' => null,
            'status' => 'published',
        ]);
        $childCategory = $this->createTestCategory([
            'name' => 'Child Category',
            'parent_id' => $cat1,
            'status' => 'published',
        ]);

        $productIds = [
            $this->createPublishedProduct(['name' => 'Cat 1 Product']),
            $this->createPublishedProduct(['name' => 'Cat 2 Product']),
            $this->createPublishedProduct(['name' => 'Cat 3 Product']),
            $this->createPublishedProduct(['name' => 'Child Cat Product']),
        ];

        DB::table('ec_product_category_product')->insert([
            ['product_id' => $productIds[0], 'category_id' => $cat1],
            ['product_id' => $productIds[1], 'category_id' => $cat2],
            ['product_id' => $productIds[2], 'category_id' => $cat3],
            ['product_id' => $productIds[3], 'category_id' => $childCategory],
        ]);

        Cache::flush();

        $topCategoriesHtml = (string) Shortcode::compile('[sg-top-categories limit="10"]', true);

        $this->assertSame(3, substr_count($topCategoriesHtml, 'sg-top-categories__item'));
        $this->assertStringNotContainsString('Empty Top Category', $topCategoriesHtml);
        $this->assertStringNotContainsString('Child Category', $topCategoriesHtml);
        $this->assertStringContainsString('sg-top-categories__img', $topCategoriesHtml);
        $this->assertStringContainsString('Category Image', $topCategoriesHtml);
        $this->assertStringContainsString('<svg', $topCategoriesHtml);
        $this->assertStringContainsString('ti-category', $topCategoriesHtml);
        $this->assertStringNotContainsString('icon-legacy', $topCategoriesHtml);

        // Remove all qualifying categories and assert empty output.
        DB::table('ec_product_category_product')->delete();

        Cache::flush();

        $emptyHtml = (string) Shortcode::compile('[sg-top-categories limit="10"]', true);
        $this->assertSame('', $emptyHtml);

        $this->assertNotSame(0, $emptyTopCategory);
        $this->assertNotSame(0, $product);
    }

    public function test_product_card_renders_post_form_for_simple_product_and_select_options_for_variations_without_n_plus_one(): void
    {
        $this->setUpShelves();

        $service = app(StorefrontShelfService::class);

        // (a) Simple in-stock product.
        $simpleId = $this->createPublishedProduct(['name' => 'Simple In Stock']);
        $simple = Product::query()->findOrFail($simpleId);

        $simpleHtml = (string) Theme::partial('sg.product-card', ['product' => $simple]);
        $this->assertStringContainsString('<form method="POST"', $simpleHtml);
        $this->assertStringContainsString('name="_token"', $simpleHtml);
        $this->assertStringContainsString('name="id"', $simpleHtml);
        $this->assertStringContainsString('data-bb-toggle="add-to-cart"', $simpleHtml);
        $this->assertStringContainsString('Add to cart', $simpleHtml);

        // (b) Product with variations.
        $variableId = $this->createPublishedProduct([
            'name' => 'Variable Product',
            'variations_count' => 2,
        ]);
        $variable = Product::query()->findOrFail($variableId);

        $variableHtml = (string) Theme::partial('sg.product-card', ['product' => $variable]);
        $this->assertStringContainsString('Select options', $variableHtml);
        $this->assertStringNotContainsString('data-bb-toggle="add-to-cart"', $variableHtml);

        // (c) Out-of-stock product.
        $outOfStockId = $this->createPublishedProduct([
            'name' => 'Out Of Stock Card',
            'quantity' => 0,
            'with_storehouse_management' => true,
        ]);
        $outOfStock = Product::query()->findOrFail($outOfStockId);

        $outOfStockHtml = (string) Theme::partial('sg.product-card', ['product' => $outOfStock]);
        $this->assertStringContainsString('View', $outOfStockHtml);
        $this->assertStringNotContainsString('data-bb-toggle="add-to-cart"', $outOfStockHtml);

        // N+1 check: 8 featured products across 2 stores.
        $storeA = $this->createTestStore($this->createTestCustomer(), ['status' => 'published']);
        $storeB = $this->createTestStore($this->createTestCustomer(), ['status' => 'published']);

        for ($i = 1; $i <= 8; $i++) {
            $this->createPublishedProduct([
                'name' => 'Featured Card '.$i,
                'is_featured' => 1,
                'store_id' => $i % 2 === 0 ? $storeA : $storeB,
            ]);
        }

        Cache::flush();

        $data = $service->resolve('featured', ['max_items' => 8]);
        $this->assertCount(8, $data['products']);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $gridHtml = (string) Theme::partial('sg.shelf-grid', [
            'products' => $data['products'],
            'title' => 'Featured Card Shelf',
            'provenance' => 'Chosen by ShugoMall',
        ]);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertStringContainsString('sg-shelf', $gridHtml);

        $variationQueries = 0;
        $storeQueries = 0;

        foreach ($queries as $query) {
            $sql = (string) ($query['query'] ?? '');

            if (str_contains($sql, 'ec_product_variations')) {
                $variationQueries++;
            }

            if (str_contains($sql, 'mp_stores')) {
                $storeQueries++;
            }
        }

        $this->assertSame(0, $variationQueries, 'Card rendering must not query ec_product_variations.');
        $this->assertSame(0, $storeQueries, 'Card rendering must not query mp_stores.');
        $this->assertNotSame(0, $storeA);
        $this->assertNotSame(0, $storeB);
    }
}
