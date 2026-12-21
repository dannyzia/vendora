<?php

namespace Botble\McpAdminApi\Support;

/**
 * The datasets the admin Tools → Export/Import screens offer.
 *
 * Each entry names the Botble exporter and importer the panel's own controller
 * uses, plus the two permission flags those routes carry. Some datasets exist on
 * one side only (orders export, license codes import, the two product importers
 * that come from their own plugin), which is why either class may be null.
 *
 * The exporter/importer managers for model translations are resolved in the
 * controller instead, because their class depends on the request's `type`.
 */
class DataSyncDatasets
{
    /**
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'products' => [
                'label' => 'Products',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\ProductExporter',
                'importer' => 'Botble\Ecommerce\Importers\ProductImporter',
                'export_permission' => 'ecommerce.export.products.index',
                'import_permission' => 'ecommerce.import.products.index',
                'options' => ['include_variations', 'chunk_size'],
            ],
            'product-categories' => [
                'label' => 'Product categories',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\ProductCategoryExporter',
                'importer' => 'Botble\Ecommerce\Importers\ProductCategoryImporter',
                'export_permission' => 'product-categories.export',
                'import_permission' => 'product-categories.import',
            ],
            'product-inventory' => [
                'label' => 'Product inventory',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\ProductInventoryExporter',
                'importer' => 'Botble\Ecommerce\Importers\ProductInventoryImporter',
                'export_permission' => 'ecommerce.product-inventory.export',
                'import_permission' => 'ecommerce.product-inventory.import',
            ],
            'product-prices' => [
                'label' => 'Product prices',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\ProductPriceExporter',
                'importer' => 'Botble\Ecommerce\Importers\ProductPriceImporter',
                'export_permission' => 'ecommerce.product-prices.export',
                'import_permission' => 'ecommerce.product-prices.import',
            ],
            'product-specifications' => [
                'label' => 'Product specifications',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\ProductSpecificationExporter',
                'importer' => 'Botble\Ecommerce\Importers\ProductSpecificationImporter',
                'export_permission' => 'ecommerce.product-specifications.export',
                'import_permission' => 'ecommerce.product-specifications.import',
            ],
            'product-license-codes' => [
                'label' => 'Product license codes',
                'plugin' => 'ecommerce',
                'exporter' => null,
                'importer' => 'Botble\Ecommerce\Importers\ProductLicenseCodeImporter',
                'export_permission' => null,
                'import_permission' => 'product-license-codes.import',
            ],
            'customers' => [
                'label' => 'Customers',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\CustomerExporter',
                'importer' => 'Botble\Ecommerce\Importers\CustomerImporter',
                'export_permission' => 'ecommerce.customers.export',
                'import_permission' => 'ecommerce.customers.import',
            ],
            'orders' => [
                'label' => 'Orders',
                'plugin' => 'ecommerce',
                'exporter' => 'Botble\Ecommerce\Exporters\OrderExporter',
                'importer' => null,
                'export_permission' => 'orders.export',
                'import_permission' => null,
            ],
            'pages' => [
                'label' => 'Pages',
                'plugin' => null,
                'exporter' => 'Botble\Page\Exporters\PageExporter',
                'importer' => 'Botble\Page\Importers\PageImporter',
                'export_permission' => 'pages.export',
                'import_permission' => 'pages.import',
            ],
            'posts' => [
                'label' => 'Blog posts',
                'plugin' => 'blog',
                'exporter' => 'Botble\Blog\Exporters\PostExporter',
                'importer' => 'Botble\Blog\Importers\PostImporter',
                'export_permission' => 'posts.export',
                'import_permission' => 'posts.import',
                'options' => ['status', 'is_featured', 'category_id', 'start_date', 'end_date', 'limit'],
            ],
            'locations' => [
                'label' => 'Locations',
                'plugin' => 'location',
                'exporter' => 'Botble\Location\Exporters\LocationExporter',
                'importer' => 'Botble\Location\Importers\LocationImporter',
                'export_permission' => 'location.export.index',
                'import_permission' => 'location.bulk-import.index',
            ],
            'theme-translations' => [
                'label' => 'Theme translations',
                'plugin' => 'translation',
                'exporter' => 'Botble\Translation\Exporters\ThemeTranslationExporter',
                'importer' => 'Botble\Translation\Importers\ThemeTranslationImporter',
                'export_permission' => 'theme-translations.export',
                'import_permission' => 'theme-translations.import',
            ],
            'other-translations' => [
                'label' => 'Other translations',
                'plugin' => 'translation',
                'exporter' => 'Botble\Translation\Exporters\OtherTranslationExporter',
                'importer' => 'Botble\Translation\Importers\OtherTranslationImporter',
                'export_permission' => 'other-translations.export',
                'import_permission' => 'other-translations.import',
            ],
            'translations' => [
                'label' => 'Model translations',
                'plugin' => 'language-advanced',
                'exporter' => null,
                'importer' => null,
                'exporter_manager' => 'Botble\LanguageAdvanced\Exporters\TranslationExporterManager',
                'importer_manager' => 'Botble\LanguageAdvanced\Importers\TranslationImporterManager',
                'export_permission' => 'translations.export',
                'import_permission' => 'translations.import',
                'requires_type' => true,
            ],
            'ali-express-products' => [
                'label' => 'AliExpress products',
                'plugin' => 'ali-express-importer',
                'exporter' => null,
                'importer' => 'Botble\AliExpressImporter\Importers\AliExpressProductImporter',
                'export_permission' => null,
                'import_permission' => 'ali-express-importer.import',
            ],
            'woocommerce-products' => [
                'label' => 'WooCommerce products',
                'plugin' => 'wordpress-importer',
                'exporter' => null,
                'importer' => 'Botble\WordpressImporter\Importers\ProductImporter',
                'export_permission' => null,
                'import_permission' => 'settings.options',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Whether this dataset can be used on this installation right now.
     *
     * @param  array<string, mixed>  $definition
     */
    public static function isAvailable(array $definition): bool
    {
        $plugin = $definition['plugin'] ?? null;

        if ($plugin !== null && ! is_plugin_active($plugin)) {
            return false;
        }

        foreach (['exporter', 'importer', 'exporter_manager', 'importer_manager'] as $classKey) {
            $class = $definition[$classKey] ?? null;

            if ($class !== null && ! class_exists($class)) {
                return false;
            }
        }

        return true;
    }
}
