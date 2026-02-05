<?php

namespace Database\Seeders;

use Botble\Base\Enums\BaseStatusEnum;
use Botble\Base\Supports\BaseSeeder;
use Botble\Ecommerce\Models\Brand;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Media\Models\MediaFile;
use Botble\Slug\Facades\SlugHelper;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Seeds products from docs/Dummy Data (WooCommerce sample CSV + local images).
 * Requires: BrandSeeder, ProductCategorySeeder, ProductTagSeeder, TaxSeeder (or run DummyProductDataSeeder first without ProductSeeder).
 * Run: php artisan db:seed --class=DocsDummyDataProductSeeder --force
 */
class DocsDummyDataProductSeeder extends BaseSeeder
{
    protected string $wooPath = 'woocommerce-sample-product-data-master/woocommerce-sample-product-data-master';

    public function run(): void
    {
        $dummyDataPath = base_path('docs/Dummy Data');
        $wooBase = $dummyDataPath.'/'.$this->wooPath;
        $csvPath = $wooBase.'/product-sample-data.csv';
        $imgDir = $wooBase.'/assets/product-img';

        if (! is_file($csvPath)) {
            $this->command->warn('CSV not found: '.$csvPath);

            return;
        }

        if (! is_dir($imgDir)) {
            $this->command->warn('Product images dir not found: '.$imgDir);

            return;
        }

        $targetDir = database_path('seeders/files/dummy-product-img');
        if (File::isDirectory($targetDir)) {
            File::deleteDirectory($targetDir);
        }
        File::ensureDirectoryExists($targetDir);
        foreach (File::allFiles($imgDir) as $file) {
            File::copy($file->getRealPath(), $targetDir.'/'.$file->getFilename());
        }

        $this->setBasePath(database_path('seeders/files'));
        $uploaded = $this->uploadFiles('dummy-product-img');
        $imageMap = $this->buildImageMap($uploaded);

        $categoryIds = ProductCategory::query()->pluck('id');
        if ($categoryIds->isEmpty()) {
            $this->command->warn('No product categories found. Run ProductCategorySeeder first.');

            return;
        }

        $brandIds = Brand::query()->pluck('id');

        $handle = fopen($csvPath, 'r');
        if ($handle === false) {
            $this->command->warn('Could not open CSV: '.$csvPath);

            return;
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);

            return;
        }

        $created = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $row = array_combine($header, array_pad($row, count($header), ''));
            if ($row === false) {
                continue;
            }

            $type = trim((string) ($row['Type'] ?? ''));
            if ($type === '' || str_contains($type, 'variable') || str_contains($type, 'variation') || str_contains($type, 'grouped')) {
                continue;
            }
            if (! str_contains($type, 'simple')) {
                continue;
            }

            $name = trim((string) ($row['Name'] ?? ''));
            if ($name === '') {
                continue;
            }

            $price = $this->parsePrice($row['Regular price'] ?? 0);
            $salePrice = $this->parsePrice($row['Sale price'] ?? null);
            $isFeatured = (int) ($row['Is featured?'] ?? 0) === 1;
            $shortDesc = trim((string) ($row['Short description'] ?? ''));
            $desc = trim((string) ($row['Description'] ?? ''));
            $imagesStr = trim((string) ($row['Images'] ?? ''));
            $images = $this->resolveImages($imagesStr, $imageMap);

            $data = [
                'name' => $name,
                'description' => $shortDesc ?: $name,
                'content' => $desc ?: $shortDesc,
                'status' => BaseStatusEnum::PUBLISHED,
                'sku' => 'DOC-'.strtoupper(Str::random(2)).'-'.random_int(100, 999),
                'price' => $price ?: 9.99,
                'sale_price' => $salePrice > 0 ? $salePrice : null,
                'is_featured' => $isFeatured,
                'quantity' => random_int(5, 50),
                'with_storehouse_management' => true,
                'images' => $images ? json_encode($images) : null,
                'views' => random_int(100, 5000),
                'length' => random_int(10, 30),
                'wide' => random_int(10, 30),
                'height' => random_int(5, 20),
                'weight' => random_int(200, 2000),
                'barcode' => $this->generateBarcode(),
            ];
            if ($brandIds->isNotEmpty()) {
                $data['brand_id'] = $brandIds->random();
            }

            $product = Product::query()->create($data);

            SlugHelper::createSlug($product, $name);
            $product->categories()->sync([$categoryIds->random()]);
            $created++;
        }

        fclose($handle);
        $this->command->info("Created {$created} products from docs/Dummy Data.");
    }

    /**
     * @param  array<int, MediaFile|array>  $uploaded
     * @return array<string, string>
     */
    protected function buildImageMap(array $uploaded): array
    {
        $map = [];
        foreach ($uploaded as $file) {
            $url = $file instanceof MediaFile ? $file->url : ($file['url'] ?? null);
            if ($url) {
                $map[basename($url)] = $url;
            }
        }

        return $map;
    }

    protected function parsePrice(mixed $value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = is_string($value) ? preg_replace('/[^0-9.]/', '', $value) : $value;

        return $v !== '' ? (float) $v : null;
    }

    /**
     * @param  array<string, string>  $imageMap
     * @return array<int, string>
     */
    protected function resolveImages(string $imagesStr, array $imageMap): array
    {
        if ($imagesStr === '') {
            return [];
        }
        $urls = array_map('trim', explode(',', $imagesStr));
        $paths = [];
        foreach ($urls as $url) {
            $filename = basename(parse_url($url, PHP_URL_PATH) ?: $url);
            if (isset($imageMap[$filename])) {
                $paths[] = $imageMap[$filename];
            }
        }

        return array_slice(array_unique($paths), 0, 4);
    }

    protected function generateBarcode(): string
    {
        $barcode = '';
        for ($i = 0; $i < 12; $i++) {
            $barcode .= (string) random_int(0, 9);
        }
        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $barcode[$i] * ($i % 2 === 0 ? 1 : 3);
        }
        $barcode .= (string) ((10 - ($sum % 10)) % 10);

        return $barcode;
    }
}
