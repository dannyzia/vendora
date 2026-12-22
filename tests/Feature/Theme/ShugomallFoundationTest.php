<?php

namespace Tests\Feature\Theme;

use Botble\Setting\Supports\SettingStore;
use Botble\Shortcode\Facades\Shortcode;
use Botble\Theme\Facades\Theme;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BotbleTestCase;
use Tests\Support\ThemeRenderHelper;

class ShugomallFoundationTest extends BotbleTestCase
{
    /**
     * @var array<int, string>
     */
    private const LEGACY_SHORTCODE_TAGS = [
        'coming-soon',
        'contact-info-boxes',
        'download-app',
        'faq',
        'featured-brands',
        'featured-product-categories',
        'featured-products',
        'flash-sale',
        'marketplace-stores',
        'newsletter-form',
        'product-category-products',
        'product-collections',
        'site-features',
        'theme-ads',
        'trending-products',
    ];

    private function loadShugomallTheme(): void
    {
        ThemeRenderHelper::activateTheme('shugomall');
        Theme::uses('shugomall');

        $basePath = platform_path('themes/shugomall');

        require $basePath.'/config.php';
        require $basePath.'/functions/functions.php';
        require $basePath.'/functions/theme-options.php';
        require $basePath.'/functions/shortcodes-legacy.php';

        $this->ensureSqliteFixtureTables();
    }

    private function loadShugomallRoutes(): void
    {
        require platform_path('themes/shugomall/routes/web.php');
    }

    /**
     * Create the minimal SQLite tables that shugomall templates and shortcodes query
     * but that the shared test harness schema does not create.
     */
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

        if (! Schema::hasTable('ec_brands')) {
            Schema::create('ec_brands', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('website')->nullable();
                $table->string('logo')->nullable();
                $table->text('description')->nullable();
                $table->integer('order')->default(0);
                $table->boolean('is_featured')->default(false);
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('faq_categories')) {
            Schema::create('faq_categories', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('description', 400)->nullable();
                $table->integer('order')->default(0);
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('faqs')) {
            Schema::create('faqs', function (Blueprint $table): void {
                $table->id();
                $table->string('question');
                $table->text('answer');
                $table->unsignedBigInteger('category_id');
                $table->string('status', 60)->default('published');
                $table->timestamps();
            });
        }
    }

    public function test_homepage_and_layouts_render_200_without_martfury_assets_leaving_vendora_untouched(): void
    {
        $this->loadShugomallTheme();
        $this->loadShugomallRoutes();

        $fullShellLayouts = ['default', 'homepage', 'full-width', 'blog-sidebar'];
        $layouts = [...$fullShellLayouts, 'coming-soon'];

        foreach ($layouts as $layout) {
            Theme::uses('shugomall');
            Theme::setUpContent('theme.shugomall::views.index');
            Theme::layout($layout);

            $response = Theme::render();
            $html = (string) $response->getContent();

            $this->assertSame(200, $response->getStatusCode(), 'Layout '.$layout.' must render with HTTP 200.');
            $this->assertNotSame('', trim($html), 'Layout '.$layout.' must render non-empty HTML.');
            $this->assertStringStartsWith('<!DOCTYPE html>', ltrim($html), 'Layout '.$layout.' must render HTML5.');
            $this->assertStringContainsString('<main id="sg-main"', $html, 'Layout '.$layout.' must render the sg-main landmark.');

            ThemeRenderHelper::assertNoLegacyMartfuryMarkers($html);

            $this->assertStringNotContainsString('owl-carousel', $html);
            $this->assertStringNotContainsString('slick', $html);
            $this->assertStringNotContainsString('Work Sans', $html);
            $this->assertStringNotContainsString('ca-pub-', $html);

            if (in_array($layout, $fullShellLayouts, true)) {
                $this->assertStringContainsString('data-sg-toggle="browse-sheet"', $html, 'Layout '.$layout.' must render the browse sheet toggle.');
                $this->assertStringContainsString('sg-footer', $html, 'Layout '.$layout.' must render the sg-footer.');
            } else {
                $this->assertStringNotContainsString('sg-masthead', $html, 'coming-soon must omit the masthead.');
                $this->assertStringNotContainsString('sg-footer', $html, 'coming-soon must omit the footer.');
            }
        }

        $this->assertFileExists(platform_path('themes/vendora/theme.json'));
    }

    public function test_adsense_head_snippet_renders_when_configured(): void
    {
        $this->loadShugomallTheme();

        DB::table('settings')->updateOrInsert(
            ['key' => 'ads_google_adsense_unit_client_id'],
            [
                'value' => 'ca-pub-0000000000000001',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );

        app(SettingStore::class)->load(true);

        $head = (string) Theme::partial('sg.head');

        $this->assertStringContainsString('googlesyndication.com/pagead/js/adsbygoogle.js', $head);
        $this->assertStringContainsString('ca-pub-0000000000000001', $head);
    }

    public function test_quick_search_ajax_returns_escaped_sg_results(): void
    {
        $this->loadShugomallTheme();
        $this->loadShugomallRoutes();

        $this->assertTrue(Route::has('public.ajax.search-products'));

        $product = (object) [
            'name' => '<script>alert("xss")</script> Safe Item',
            'url' => 'https://example.test/products/safe-item',
            'image' => null,
            'front_sale_price_with_taxes' => 10.0,
        ];

        $html = (string) view('theme.shugomall::views.ecommerce.includes.ajax-search-results', [
            'products' => collect([$product]),
            'queries' => ['q' => 'safe'],
        ])->render();

        $this->assertStringContainsString('class="sg-search-results"', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $html);
        $this->assertStringContainsString('Safe Item', $html);

        $emptyHtml = (string) view('theme.shugomall::views.ecommerce.includes.ajax-search-results', [
            'products' => collect(),
            'queries' => [],
        ])->render();

        $this->assertStringContainsString('sg-search-results', $emptyHtml);
        $this->assertStringContainsString('No products found.', $emptyHtml);
    }

    public function test_typography_suppresses_external_google_fonts(): void
    {
        $this->loadShugomallTheme();

        $fontFamilies = Theme::typography()->getFontFamilies();

        $this->assertArrayHasKey('primary', $fontFamilies);
        $this->assertFalse($fontFamilies['primary']->isGoogleFont());

        $cssVariables = Theme::typography()->renderCssVariables();

        $this->assertStringContainsString('--primary-font', $cssVariables);
        $this->assertStringNotContainsString('fonts.googleapis.com', $cssVariables);
        $this->assertStringNotContainsString('fonts.googleapis.com', Theme::header());
    }

    public function test_vendor_registration_checkbox_ajax_error_renders_next_to_checkbox(): void
    {
        $sourcePath = platform_path('themes/shugomall/public/js/sg-storefront.js');
        $publishedPath = public_path('themes/shugomall/js/sg-storefront.js');

        $this->assertFileExists($sourcePath);
        $this->assertFileExists($publishedPath);

        $source = (string) file_get_contents($sourcePath);
        $published = (string) file_get_contents($publishedPath);

        $this->assertSame($published, $source, 'Published sg-storefront.js must match the theme source byte-for-byte.');
        $this->assertStringContainsString('422', $source);
        $this->assertStringContainsString("input.type !== 'checkbox'", $source);
        $this->assertStringContainsString('.sg-field-error', $source);
        $this->assertStringContainsString("setAttribute('role', 'alert')", $source);
        $this->assertStringContainsString('aria-invalid', $source);
        $this->assertStringContainsString("event.key === 'Escape'", $source);
        $this->assertStringContainsString("event.key !== 'Tab'", $source);
        $this->assertStringContainsString('event.shiftKey', $source);
    }

    public function test_all_15_legacy_vendora_shortcodes_compile_without_raw_tags_or_martfury_markers(): void
    {
        $this->loadShugomallTheme();

        $codes = [
            'coming-soon' => '[coming-soon title="Launch" subtitle="Soon" time="2027-01-01T00:00:00+06:00"][/coming-soon]',
            'contact-info-boxes' => '[contact-info-boxes title="Contact" box1_title="Dhaka" box1_details="Office"][/contact-info-boxes]',
            'download-app' => '[download-app][/download-app]',
            'faq' => '[faq title="FAQs"][/faq]',
            'featured-brands' => '[featured-brands title="Brands" limit="4"][/featured-brands]',
            'featured-product-categories' => '[featured-product-categories title="Categories"][/featured-product-categories]',
            'featured-products' => '[featured-products title="Featured" limit="4"][/featured-products]',
            'flash-sale' => '[flash-sale title="Sale" flash_sale_id="1"][/flash-sale]',
            'marketplace-stores' => '[marketplace-stores title="Stores" limit="4"][/marketplace-stores]',
            'newsletter-form' => '[newsletter-form title="Newsletter"][/newsletter-form]',
            'product-category-products' => '[product-category-products title="Category" category_id="1"][/product-category-products]',
            'product-collections' => '[product-collections title="Collections"][/product-collections]',
            'site-features' => '[site-features][/site-features]',
            'theme-ads' => '[theme-ads][/theme-ads]',
            'trending-products' => '[trending-products title="Trending" limit="4"][/trending-products]',
        ];

        $this->assertSame(self::LEGACY_SHORTCODE_TAGS, array_keys($codes));

        $compiledAll = '';

        foreach ($codes as $tag => $code) {
            $compiled = (string) Shortcode::compile($code, true);

            $compiledAll .= $compiled;
            $this->assertStringNotContainsString('['.$tag, $compiled, 'Raw shortcode ['.$tag.'] was rendered.');
        }

        ThemeRenderHelper::assertNoRawShortcodes($compiledAll, self::LEGACY_SHORTCODE_TAGS);
        ThemeRenderHelper::assertNoLegacyMartfuryMarkers($compiledAll);

        $this->assertSame('', (string) Shortcode::compile($codes['theme-ads'], true));
        $this->assertSame('', (string) Shortcode::compile($codes['site-features'], true));
        $this->assertSame('', (string) Shortcode::compile($codes['download-app'], true));

        $this->assertStringContainsString('sg-contact-info', (string) Shortcode::compile($codes['contact-info-boxes'], true));
        $this->assertStringContainsString('Dhaka', (string) Shortcode::compile($codes['contact-info-boxes'], true));
        $this->assertStringContainsString('sg-coming-soon', (string) Shortcode::compile($codes['coming-soon'], true));
    }
}
