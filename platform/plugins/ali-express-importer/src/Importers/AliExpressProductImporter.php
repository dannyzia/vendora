<?php

namespace Botble\AliExpressImporter\Importers;

use Botble\AliExpressImporter\Models\AliExpressImportLog;
use Botble\AliExpressImporter\Services\AliExpressScraper;
use Botble\DataSynchronize\Contracts\Importer\WithMapping;
use Botble\DataSynchronize\Importer\ImportColumn;
use Botble\DataSynchronize\Importer\Importer;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Services\Products\StoreProductService;
use Botble\Media\Facades\RvMedia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AliExpressProductImporter extends Importer implements WithMapping
{
    protected AliExpressScraper $scraper;

    protected StoreProductService $storeProductService;

    public function __construct()
    {
        $this->scraper = new AliExpressScraper;
        $this->storeProductService = new StoreProductService;
    }

    public function getLabel(): string
    {
        return trans('plugins/ali-express-importer::ali-express-importer.import_products');
    }

    public function chunkSize(): int
    {
        return 5; // Process 5 products at a time
    }

    public function getValidateUrl(): string
    {
        return route('tools.data-synchronize.import.ali-express-products.validate');
    }

    public function getImportUrl(): string
    {
        return route('tools.data-synchronize.import.ali-express-products.store');
    }

    public function getDownloadExampleUrl(): ?string
    {
        return route('tools.data-synchronize.import.ali-express-products.download-example');
    }

    public function columns(): array
    {
        return [
            ImportColumn::make('url')
                ->label(trans('plugins/ali-express-importer::ali-express-importer.url'))
                ->rules(['required', 'url', 'regex:/aliexpress\.com\/item/']),
            ImportColumn::make('category_id')
                ->label(trans('plugins/ali-express-importer::ali-express-importer.category'))
                ->rules(['nullable', 'exists:ec_product_categories,id']),
        ];
    }

    public function handle(array $data): int
    {
        $imported = 0;

        foreach ($data as $row) {
            try {
                DB::beginTransaction();

                // Scrape product data from AliExpress
                $productData = $this->scraper->scrapeProduct($row['url']);

                if (empty($productData['productId'])) {
                    throw new \Exception('Could not extract product data from URL');
                }

                // Check if product already exists
                if ($this->productExists($productData['productId'])) {
                    Log::info("Product {$productData['productId']} already exists, skipping");
                    $this->logImport($row['url'], null, 'skipped', 'Product already exists');

                    continue;
                }

                // Download images
                $images = $this->downloadImages($productData['images'] ?? [], 'products');
                $variantImages = $this->downloadImages($productData['variantPhotos'] ?? [], 'products/variants');
                $descriptionImages = $this->downloadImages($productData['descriptionImages'] ?? [], 'products/descriptions');

                // Prepare product data
                $request = new Request([
                    'name' => $productData['title'],
                    'description' => Str::limit($productData['title'], 200),
                    'content' => $productData['description'] ?? '',
                    'price' => $productData['price'] ?? 0,
                    'sale_price' => $productData['salePrice'],
                    'sku' => 'ALI-'.$productData['productId'],
                    'status' => 'published',
                    'product_type' => 'physical',
                    'stock_status' => 'in_stock',
                    'quantity' => 100,
                    'with_storehouse_management' => false,
                    'image' => $images[0] ?? null,
                    'images' => array_slice($images, 1),
                    'categories' => $row['category_id'] ? [$row['category_id']] : [],
                    'meta_data' => [
                        'aliexpress_product_id' => $productData['productId'],
                        'aliexpress_source_url' => $row['url'],
                    ],
                ]);

                // Create product
                $product = new Product;
                $product = $this->storeProductService->execute($request, $product);

                // Log successful import
                $this->logImport(
                    $row['url'],
                    $product->id,
                    'success',
                    null,
                    count($images) + count($descriptionImages),
                    count($productData['variants'] ?? [])
                );

                DB::commit();
                $imported++;
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error('Failed to import product: '.$e->getMessage(), [
                    'url' => $row['url'] ?? 'unknown',
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);

                $this->logImport($row['url'] ?? 'unknown', null, 'failed', $e->getMessage());
            }
        }

        return $imported;
    }

    public function map(mixed $row): array
    {
        return [
            'url' => $row['url'] ?? $row[0] ?? '',
            'category_id' => $row['category_id'] ?? $row[1] ?? null,
        ];
    }

    protected function downloadImages(array $imageUrls, string $folder = 'products'): array
    {
        $downloadedImages = [];

        foreach ($imageUrls as $imageUrl) {
            if (empty($imageUrl)) {
                continue;
            }

            try {
                $result = RvMedia::uploadFromUrl($imageUrl, 0, $folder);

                if (! $result['error']) {
                    $downloadedImages[] = $result['data']->url;
                } else {
                    Log::warning('Failed to download image: '.$imageUrl, [
                        'error' => $result['message'] ?? 'Unknown error',
                    ]);
                }
            } catch (\Exception $e) {
                Log::warning('Exception downloading image: '.$imageUrl, [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $downloadedImages;
    }

    protected function productExists(string $aliexpressId): bool
    {
        return Product::where('sku', 'ALI-'.$aliexpressId)->exists();
    }

    protected function logImport(
        string $url,
        ?int $productId,
        string $status,
        ?string $errorMessage = null,
        int $imagesCount = 0,
        int $variantsCount = 0
    ): void {
        try {
            AliExpressImportLog::create([
                'url' => $url,
                'product_id' => $productId,
                'status' => $status,
                'error_message' => $errorMessage,
                'imported_images_count' => $imagesCount,
                'imported_variants_count' => $variantsCount,
            ]);
        } catch (\Exception $e) {
            Log::error('Failed to create import log: '.$e->getMessage());
        }
    }

    public function handleManualImport(array $productData, int $categoryId): int
    {
        try {
            DB::beginTransaction();

            // Check if product already exists
            if ($this->productExists($productData['productId'])) {
                Log::info("Product {$productData['productId']} already exists, skipping");
                $this->logImport('manual_import', null, 'skipped', 'Product already exists');

                return 0;
            }

            // Download images
            $images = $this->downloadImages($productData['images'] ?? [], 'products');

            // Prepare product data
            $request = new Request([
                'name' => $productData['title'],
                'description' => Str::limit($productData['title'], 200),
                'content' => $productData['description'] ?? '',
                'price' => $productData['price'] ?? 0,
                'sale_price' => $productData['salePrice'],
                'sku' => 'ALI-'.$productData['productId'],
                'status' => 'published',
                'product_type' => 'physical',
                'stock_status' => 'in_stock',
                'quantity' => 100,
                'with_storehouse_management' => false,
                'image' => $images[0] ?? null,
                'images' => array_slice($images, 1),
                'categories' => [$categoryId],
                'meta_data' => [
                    'aliexpress_product_id' => $productData['productId'],
                    'aliexpress_source_url' => 'manual_import',
                ],
            ]);

            // Create product
            $product = new Product;
            $product = $this->storeProductService->execute($request, $product);

            // Log successful import
            $this->logImport(
                'manual_import',
                $product->id,
                'success',
                null,
                count($images),
                0
            );

            DB::commit();

            return 1;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to import manual product: '.$e->getMessage(), [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->logImport('manual_import', null, 'failed', $e->getMessage());
            throw $e;
        }
    }

    public function handleSimpleManualImport(array $data): int
    {
        try {
            DB::beginTransaction();

            $sku = $data['sku'] ?: 'MANUAL-'.time().'-'.rand(1000, 9999);

            // Check if product with this SKU already exists
            if (Product::where('sku', $sku)->exists()) {
                throw new \Exception('Product with this SKU already exists');
            }

            // Download images if URLs are provided
            $images = [];
            if (! empty($data['images'])) {
                $images = $this->downloadImages($data['images'], 'products');
            }

            // Prepare product data
            $request = new Request([
                'name' => $data['title'],
                'description' => $data['description'] ?: Str::limit($data['title'], 200),
                'content' => $data['description'] ?: '',
                'price' => $data['price'],
                'sale_price' => $data['sale_price'],
                'sku' => $sku,
                'status' => 'published',
                'product_type' => 'physical',
                'stock_status' => 'in_stock',
                'quantity' => 100,
                'with_storehouse_management' => false,
                'image' => $images[0] ?? null,
                'images' => count($images) > 1 ? array_slice($images, 1) : [],
                'categories' => [$data['category_id']],
            ]);

            // Create product
            $product = new Product;
            $product = $this->storeProductService->execute($request, $product);

            // Log successful import
            $this->logImport(
                'manual_form_import',
                $product->id,
                'success',
                null,
                count($images),
                0
            );

            DB::commit();

            return 1;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to import simple manual product: '.$e->getMessage());
            throw $e;
        }
    }
}
