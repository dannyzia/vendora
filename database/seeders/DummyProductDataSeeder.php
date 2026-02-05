<?php

namespace Database\Seeders;

use Botble\Base\Supports\BaseSeeder;
use Botble\Ecommerce\Database\Seeders\CurrencySeeder;
use Botble\Ecommerce\Database\Seeders\TaxSeeder;

/**
 * Seeds only product-related data (no prepareRun).
 * Run: php artisan db:seed --class=DummyProductDataSeeder --force
 */
class DummyProductDataSeeder extends BaseSeeder
{
    public function run(): void
    {
        $this->call([
            CurrencySeeder::class,
            BrandSeeder::class,
            ProductCategorySeeder::class,
            ProductCollectionSeeder::class,
            ProductLabelSeeder::class,
            ProductAttributeSeeder::class,
            ProductTagSeeder::class,
            TaxSeeder::class,
            ProductSeeder::class,
        ]);
    }
}
