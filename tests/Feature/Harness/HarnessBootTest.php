<?php

namespace Tests\Feature\Harness;

use Botble\Base\Providers\BaseServiceProvider;
use Botble\Ecommerce\Providers\EcommerceServiceProvider;
use Botble\Marketplace\Providers\MarketplaceServiceProvider;
use Botble\Theme\Facades\Theme;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Tests\Support\BotbleTestCase;
use Tests\Support\ThemeRenderHelper;

class HarnessBootTest extends BotbleTestCase
{
    public function test_harness_boots_botble_providers_plugins_and_theme(): void
    {
        $loadedProviders = array_keys($this->app->getLoadedProviders());

        $this->assertContains(BaseServiceProvider::class, $loadedProviders);
        $this->assertContains(EcommerceServiceProvider::class, $loadedProviders);
        $this->assertContains(MarketplaceServiceProvider::class, $loadedProviders);
        $this->assertTrue(is_plugin_active('ecommerce'));
        $this->assertTrue(is_plugin_active('marketplace'));
        $this->assertTrue(Schema::hasTable('ec_products'));
        $this->assertTrue(Schema::hasTable('ec_product_categories'));

        ThemeRenderHelper::activateTheme('vendora');

        $this->assertSame('vendora', Theme::getThemeName());
        $this->assertArrayHasKey('theme.vendora', View::getFinder()->getHints());
    }

    public function test_harness_runs_baseline_named_test_on_sqlite_in_memory(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        $customerId = $this->createTestCustomer();
        $storeId = $this->createTestStore($customerId);
        $categoryId = $this->createTestCategory();
        $productId = $this->createTestProduct(['store_id' => $storeId]);
        $pageId = $this->createTestPage();

        $this->assertGreaterThan(0, $customerId);
        $this->assertGreaterThan(0, $storeId);
        $this->assertGreaterThan(0, $categoryId);
        $this->assertGreaterThan(0, $productId);
        $this->assertGreaterThan(0, $pageId);
        $this->assertDatabaseHas('ec_customers', ['id' => $customerId]);
        $this->assertDatabaseHas('mp_stores', ['id' => $storeId, 'customer_id' => $customerId]);
        $this->assertDatabaseHas('ec_products', ['id' => $productId, 'store_id' => $storeId]);
        $this->assertDatabaseHas('ec_product_categories', ['id' => $categoryId]);
        $this->assertDatabaseHas('pages', ['id' => $pageId]);
    }

    public function test_mysql_suite_example_points_at_local_test_database_and_never_production(): void
    {
        $path = base_path('phpunit.mysql.xml.example');

        $this->assertFileExists($path);

        $contents = (string) file_get_contents($path);

        $this->assertStringContainsString('127.0.0.1', $contents);
        $this->assertStringContainsString('3306', $contents);
        $this->assertStringContainsString('shugomall_test', $contents);
        $this->assertStringContainsString('force="true"', $contents);
        $this->assertStringContainsString('tests/Feature/Auction', $contents);
        $this->assertStringNotContainsString('3307', $contents);
        $this->assertStringNotContainsString('116.202.88.6', $contents);
        $this->assertStringNotContainsString('stackcp', strtolower($contents));

        $xml = simplexml_load_string($contents);
        $this->assertNotFalse($xml, 'phpunit.mysql.xml.example must be valid XML.');
    }

    public function test_harness_discovers_plugin_tests_without_breaking_unit_and_feature_suites(): void
    {
        $path = base_path('phpunit.xml');

        $this->assertFileExists($path);

        $xml = simplexml_load_string((string) file_get_contents($path));
        $this->assertNotFalse($xml, 'phpunit.xml must be valid XML.');

        $suites = [];

        foreach ($xml->testsuites->testsuite as $testsuite) {
            $suites[(string) $testsuite['name']] = $testsuite;
        }

        $this->assertArrayHasKey('Unit', $suites);
        $this->assertArrayHasKey('Feature', $suites);
        $this->assertArrayHasKey('Plugins', $suites);

        $pluginDirectory = (string) $suites['Plugins']->directory;
        $this->assertSame('platform/plugins/*/tests', $pluginDirectory);
        $this->assertSame('Test.php', (string) $suites['Plugins']->directory['suffix']);

        $pluginTestFiles = [];

        foreach ((array) glob(base_path('platform/plugins/*/tests'), GLOB_ONLYDIR) as $testsDirectory) {
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($testsDirectory, RecursiveDirectoryIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if ($file instanceof SplFileInfo && $file->isFile() && str_ends_with($file->getFilename(), 'Test.php')) {
                    $pluginTestFiles[] = $file->getPathname();
                }
            }
        }

        $this->assertGreaterThan(0, count($pluginTestFiles));
    }
}
