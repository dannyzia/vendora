<?php

namespace Tests\Feature\Theme;

use Illuminate\Support\Facades\Route;
use Tests\Support\BotbleTestCase;

class ShugomallCatalogAndPdpTest extends BotbleTestCase
{
    /**
     * Ecommerce templates that build the catalog, filter rail, and sort control.
     *
     * @var array<int, string>
     */
    private const CATALOG_TEMPLATES = [
        'views/ecommerce/search.blade.php',
        'views/ecommerce/products.blade.php',
        'views/ecommerce/product-category.blade.php',
        'views/ecommerce/includes/filters.blade.php',
        'views/ecommerce/includes/filters/categories-list.blade.php',
        'views/ecommerce/includes/sort.blade.php',
    ];

    private function themePath(string $relative = ''): string
    {
        return platform_path('themes/shugomall'.($relative === '' ? '' : '/'.$relative));
    }

    private function readThemeFile(string $relative): string
    {
        $path = $this->themePath($relative);

        $this->assertFileExists($path, 'Missing theme file: '.$relative);

        return (string) file_get_contents($path);
    }

    /**
     * @param  array<int, string>  $relativePaths
     */
    private function readThemeFiles(array $relativePaths): string
    {
        $contents = '';

        foreach ($relativePaths as $relativePath) {
            $contents .= "\n/* ".$relativePath." */\n".$this->readThemeFile($relativePath);
        }

        return $contents;
    }

    private function compileBladeSource(string $source): string
    {
        return (string) app('blade.compiler')->compileString($source);
    }

    private function lintPhpSource(string $source): int
    {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'sg-blade-lint-');

        if ($temporaryPath === false) {
            $this->fail('Could not create a temporary file for the Blade lint check.');
        }

        file_put_contents($temporaryPath, $source);

        $output = [];
        $exitCode = 0;

        exec(escapeshellarg(PHP_BINARY).' -l '.escapeshellarg($temporaryPath).' 2>&1', $output, $exitCode);

        @unlink($temporaryPath);

        $this->assertSame(0, $exitCode, 'Compiled Blade failed PHP lint: '.implode("\n", $output));

        return $exitCode;
    }

    public function test_catalog_filters_by_discounted_only_and_min_max_price_without_price_slider_hook(): void
    {
        $this->assertNotEmpty(self::CATALOG_TEMPLATES);

        $catalog = $this->readThemeFiles(self::CATALOG_TEMPLATES);

        $this->assertStringContainsString('bb-product-items-wrapper', $catalog);
        $this->assertStringContainsString('bb-product-form-filter', $catalog);
        $this->assertStringContainsString('data-bb-toggle="product-form-filter"', $catalog);

        $this->assertMatchesRegularExpression(
            '/<input[^>]*type="number"[^>]*name="min_price"/',
            $catalog,
            'The catalog must use a numeric min_price input, not the price slider.'
        );
        $this->assertMatchesRegularExpression(
            '/<input[^>]*type="number"[^>]*name="max_price"/',
            $catalog,
            'The catalog must use a numeric max_price input, not the price slider.'
        );

        $this->assertStringContainsString('name="discounted_only"', $catalog);
        $this->assertStringContainsString('name="sort-by"', $catalog);
        $this->assertStringContainsString('name="layout"', $catalog);

        $this->assertStringNotContainsString('.bb-product-price-filter', $catalog);
        $this->assertStringNotContainsString('bb-product-price-filter', $catalog);
        $this->assertStringNotContainsString('price-slider', $catalog);
    }

    public function test_pdp_and_gallery_render_without_slick_or_lightgallery_assets(): void
    {
        $sources = [
            'views/ecommerce/product.blade.php',
            'views/ecommerce/includes/product-gallery.blade.php',
            'public/js/sg-gallery.js',
            'config.php',
        ];

        $combined = $this->readThemeFiles($sources);
        $lowercased = strtolower($combined);

        $this->assertStringNotContainsString('slick', $lowercased, 'The PDP must not load slick.');
        $this->assertStringNotContainsString('lightgallery', $lowercased, 'The PDP must not load lightgallery.');
        $this->assertStringNotContainsString('light-gallery', $lowercased, 'The PDP must not load a light-gallery library.');

        $this->assertStringContainsString('id="hidden-product-id"', $combined);
        $this->assertStringContainsString('id="hidden-product-is_out_of_stock"', $combined);
        $this->assertStringContainsString('data-bb-toggle="add-to-cart-in-form"', $combined);
        $this->assertStringContainsString('bb-product-price', $combined);
        $this->assertStringContainsString('number-items-available', $combined);
        $this->assertStringContainsString('bb-product-gallery-wrapper', $combined);
        $this->assertStringContainsString('shugomall_returns_policy_url', $combined);

        $this->assertStringContainsString('data-sg-gallery', $combined);
    }

    public function test_cart_add_update_remove_and_plugin_fallback_cart_has_zero_cross_sell(): void
    {
        $this->assertFileDoesNotExist(
            $this->themePath('views/ecommerce/cart.blade.php'),
            'The shugomall theme must not fork Botble cart.blade.php (F-19).'
        );

        $css = $this->readThemeFile('public/css/shugo.css');

        $this->assertStringContainsString('--sg-teal-700: #0F6B5F;', $css);
        $this->assertStringContainsString('.bb-cart-table', $css);
        $this->assertStringContainsString('.content-page .table', $css);
        $this->assertStringContainsString('var(--sg-teal-700)', $css);
        $this->assertStringContainsString('.checkout-content .btn-primary', $css);

        $this->assertStringContainsString('Existing Botble cart and checkout markup: CSS only, no view override.', $css);

        Route::getRoutes()->refreshNameLookups();

        $mutatingCartRoutes = [
            'public.cart.add-by-url',
            'public.cart.add-to-cart',
            'public.cart.update',
            'public.cart.remove',
            'public.cart.destroy',
        ];

        foreach ($mutatingCartRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);

            $this->assertNotNull($route, 'Route '.$routeName.' must exist.');

            $this->assertContains(
                'throttle:sg-cart',
                $route->middleware(),
                'Route '.$routeName.' must carry the throttle:sg-cart middleware.'
            );
        }
    }

    public function test_quick_view_resolves_shugomall_override_without_plugin_parse_error_and_checkout_applies_theme_colors(): void
    {
        $quickViewPath = 'views/ecommerce/quick-view.blade.php';

        $quickViewSource = $this->readThemeFile($quickViewPath);

        $this->assertStringContainsString('bb-quick-view-content', $quickViewSource);
        $this->assertStringContainsString('data-bb-toggle="add-to-cart-in-form"', $quickViewSource);
        $this->assertStringContainsString('id="hidden-product-id"', $quickViewSource);

        $compiledQuickView = $this->compileBladeSource($quickViewSource);

        $this->assertNotSame('', trim($compiledQuickView));
        $this->assertStringNotContainsString('@csrf', $compiledQuickView);
        $this->lintPhpSource($compiledQuickView);

        $this->assertFileDoesNotExist(
            $this->themePath('views/ecommerce/orders/checkout.blade.php'),
            'The shugomall theme must not fork Botble checkout.blade.php.'
        );
        $this->assertFileDoesNotExist(
            $this->themePath('views/orders/checkout.blade.php'),
            'The shugomall theme must not fork Botble checkout.blade.php.'
        );

        $themeOptions = $this->readThemeFile('functions/theme-options.php');

        $this->assertMatchesRegularExpression(
            "/name\('primary_color'\)[\s\S]*?defaultValue\('#0F6B5F'\)/",
            $themeOptions,
            'primary_color must default to #0F6B5F.'
        );
        $this->assertMatchesRegularExpression(
            "/name\('checkout_primary_color'\)[\s\S]*?defaultValue\('#0F6B5F'\)/",
            $themeOptions,
            'checkout_primary_color must default to #0F6B5F.'
        );
    }

    public function test_pdp_and_quick_view_expose_product_detail_class_and_plugin_gallery_structure(): void
    {
        $productSource = $this->readThemeFile('views/ecommerce/product.blade.php');
        $quickViewSource = $this->readThemeFile('views/ecommerce/quick-view.blade.php');
        $gallerySource = $this->readThemeFile('views/ecommerce/includes/product-gallery.blade.php');

        $this->assertMatchesRegularExpression(
            '/<section[^>]*class="[^"]*\bbb-product-detail\b[^"]*"[^>]*id="bb-product-detail"/',
            $productSource,
            'The PDP root element must carry the bb-product-detail class and id="bb-product-detail".'
        );
        $this->assertStringContainsString('id="bb-product-detail"', $productSource);

        $this->assertMatchesRegularExpression(
            '/<div[^>]*class="[^"]*\bbb-product-detail\b[^"]*"/',
            $quickViewSource,
            'The quick-view root element must carry the bb-product-detail class.'
        );

        $this->assertMatchesRegularExpression(
            '/class="bb-product-gallery"[^>]*data-placeholder=/',
            $gallerySource,
            'The gallery must expose .bb-product-gallery with data-placeholder.'
        );
        $this->assertStringContainsString('bb-product-gallery-images', $gallerySource);
        $this->assertStringContainsString('bb-product-gallery-thumbnails', $gallerySource);
        $this->assertMatchesRegularExpression(
            '/class="bb-product-gallery-images[^"]*"[^>]*>\s*@foreach[\s\S]*?<a\s+href=/',
            $gallerySource,
            'Image slide anchors must live inside the .bb-product-gallery-images container.'
        );
        $this->assertMatchesRegularExpression(
            '/class="bb-product-gallery-thumbnails[^"]*"[^>]*>[\s\S]*?@foreach[\s\S]*?<div>/',
            $gallerySource,
            'Thumbnail wrappers must live inside the .bb-product-gallery-thumbnails container.'
        );

        foreach ([$productSource, $quickViewSource, $gallerySource] as $bladeSource) {
            $compiled = $this->compileBladeSource($bladeSource);

            $this->assertNotSame('', trim($compiled));
            $this->lintPhpSource($compiled);
        }
    }

    public function test_sg_gallery_rebinds_after_variation_swap_with_delegated_events_and_mutation_observer(): void
    {
        $galleryJs = $this->readThemeFile('public/js/sg-gallery.js');
        $lowercased = strtolower($galleryJs);

        $this->assertStringContainsString("root.addEventListener('click'", $galleryJs);
        $this->assertStringContainsString("root.addEventListener('keydown'", $galleryJs);

        $this->assertMatchesRegularExpression(
            '/const\s+slides\s*=\s*\(\)\s*=>[^;]*\.bb-product-gallery-images\s*>\s*a/',
            $galleryJs,
            'Slides must be queried lazily through a function for .bb-product-gallery-images > a.'
        );
        $this->assertMatchesRegularExpression(
            '/const\s+thumbs\s*=\s*\(\)\s*=>[^;]*\.bb-product-gallery-thumbnails\s*>\s*div/',
            $galleryJs,
            'Thumbnails must be queried lazily through a function for .bb-product-gallery-thumbnails > div.'
        );

        $this->assertStringContainsString('new MutationObserver', $galleryJs);
        $this->assertMatchesRegularExpression(
            '/new\s+MutationObserver\([\s\S]*?\)\s*\.observe\(root,\s*\{\s*childList:\s*true,\s*subtree:\s*true\s*\}\)/',
            $galleryJs,
            'A MutationObserver must observe the gallery root with childList and subtree.'
        );
        $this->assertStringContainsString('select(0)', $galleryJs);

        $this->assertStringNotContainsString('slick', $lowercased);
        $this->assertStringNotContainsString('lightgallery', $lowercased);
    }

    public function test_catalog_sort_uses_unique_ids_underscore_values_preserving_query_and_filter_form_fallback(): void
    {
        $sortSource = $this->readThemeFile('views/ecommerce/includes/sort.blade.php');
        $searchSource = $this->readThemeFile('views/ecommerce/search.blade.php');
        $storefrontJs = $this->readThemeFile('public/js/sg-storefront.js');

        $this->assertMatchesRegularExpression('/<form[^>]*method="GET"/', $sortSource);
        $this->assertStringContainsString('id="{{ $sortId }}"', $sortSource);
        $this->assertStringContainsString('value="default_sorting"', $sortSource);
        $this->assertStringContainsString('value="price_asc"', $sortSource);
        $this->assertStringContainsString('value="price_desc"', $sortSource);
        $this->assertStringContainsString('value="date_desc"', $sortSource);
        $this->assertStringNotContainsString('data-bb-toggle="product-sort-by"', $sortSource);

        $this->assertStringContainsString("Arr::except(request()->query(), ['sort-by', 'page'])", $sortSource);
        $this->assertStringContainsString('type="hidden" name="{{ $name }}" value="{{ $value }}"', $sortSource);

        $this->assertStringContainsString("'sortId' => 'sg-sort-mobile'", $searchSource);
        $this->assertStringContainsString("'sortId' => 'sg-sort-desktop'", $searchSource);
        $this->assertStringNotContainsString('id="sg-sort-by"', $searchSource);

        $this->assertStringContainsString("doc.addEventListener('change'", $storefrontJs);
        $this->assertStringContainsString('[data-sg-sort-select]', $storefrontJs);
        $this->assertStringContainsString('input[name="sort-by"]', $storefrontJs);
        $this->assertStringContainsString('form.bb-product-form-filter', $storefrontJs);
        $this->assertStringContainsString('requestSubmit', $storefrontJs);
        $this->assertMatchesRegularExpression('/else\s*\{[\s\S]*?\.submit\(\)/', $storefrontJs);
    }

    public function test_page_view_uses_page_template_layout_wrapper_and_cleaned_content(): void
    {
        $pageSource = $this->readThemeFile('views/page.blade.php');
        $css = $this->readThemeFile('public/css/shugo.css');

        $this->assertMatchesRegularExpression(
            '/Theme::layout\(\$page->template\s*\?:\s*\x27default\x27\)/',
            $pageSource,
            'The page view must set the layout from $page->template with a default fallback.'
        );
        $this->assertStringContainsString('sg-container sg-page', $pageSource);
        $this->assertStringContainsString('@if ($page->template !== \'homepage\')', $pageSource);
        $this->assertStringContainsString('<h1', $pageSource);
        $this->assertStringContainsString('BaseHelper::clean($page->content)', $pageSource);
        $this->assertStringContainsString('PAGE_FILTER_FRONT_PAGE_CONTENT', $pageSource);
        $this->assertDoesNotMatchRegularExpression(
            '/\{!!\s*\$page->content\s*!!\}/',
            $pageSource,
            'The page view must not echo raw $page->content without BaseHelper::clean.'
        );

        $compiled = $this->compileBladeSource($pageSource);

        $this->assertNotSame('', trim($compiled));
        $this->lintPhpSource($compiled);

        $this->assertStringContainsString('.sg-page__header', $css);
        $this->assertStringContainsString('.sg-page__title', $css);
        $this->assertStringContainsString('.sg-search__category', $css);
        $this->assertStringContainsString('.sg-search__input', $css);
    }
}
