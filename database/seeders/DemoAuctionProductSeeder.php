<?php

namespace Database\Seeders;

use Botble\Base\Facades\MetaBox;
use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Vendora\Auction\Models\Auction;

class DemoAuctionProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $category = ProductCategory::query()->first();

        if (! $category) {
            $this->command->error('No product categories found. Please create categories first.');

            return;
        }

        $demoProducts = [
            [
                'name' => 'Apple iPhone 15 Pro - 256GB (Used)',
                'description' => 'Gently used iPhone 15 Pro in excellent condition. Includes original box and accessories. No scratches on screen, minor wear on edges.',
                'content' => '<p>This iPhone 15 Pro has been carefully used for 3 months. All functions work perfectly. Battery health at 98%. Includes:</p><ul><li>Original box</li><li>Lightning cable</li><li>20W USB-C charger</li><li>Screen protector applied</li></ul>',
                'starting_price' => 850.00,
                'reserve_price' => 950.00,
                'buy_now_price' => 1100.00,
                'duration' => 3,
                'condition' => 'used',
                'image' => 'products/iphone-15-pro.jpg',
            ],
            [
                'name' => 'Samsung 65" QLED 4K Smart TV (New)',
                'description' => 'Brand new unopened Samsung QLED TV. Latest 2024 model with Quantum HDR and Object Tracking Sound.',
                'content' => '<p>Factory sealed Samsung 65" QLED Smart TV featuring:</p><ul><li>4K UHD Resolution</li><li>Quantum Processor 4K</li><li>Motion Xcelerator Turbo+</li><li>Built-in Alexa & Google Assistant</li><li>3-Year Warranty</li></ul>',
                'starting_price' => 900.00,
                'reserve_price' => 1200.00,
                'buy_now_price' => 1499.00,
                'duration' => 7,
                'condition' => 'new',
                'image' => 'products/samsung-qled-tv.jpg',
            ],
            [
                'name' => 'Vintage Rolex Submariner Watch (1985)',
                'description' => 'Authentic vintage Rolex Submariner from 1985. Recently serviced with original box and papers. A true collector\'s item.',
                'content' => '<p>This rare Rolex Submariner is in outstanding condition for its age. Recently serviced by authorized Rolex service center. Includes:</p><ul><li>Original box</li><li>Original papers & certificates</li><li>Service history</li><li>Authenticity guarantee</li></ul><p>Perfect for collectors or as an investment piece.</p>',
                'starting_price' => 5000.00,
                'reserve_price' => 7500.00,
                'buy_now_price' => 9500.00,
                'duration' => 10,
                'condition' => 'used',
                'image' => 'products/rolex-submariner.jpg',
            ],
            [
                'name' => 'Canon EOS R5 Mirrorless Camera Body (Like New)',
                'description' => 'Professional full-frame mirrorless camera with only 2,000 shutter actuations. Pristine condition, used for studio work only.',
                'content' => '<p>This Canon EOS R5 is practically brand new with minimal use. Features:</p><ul><li>45MP Full-Frame Sensor</li><li>8K Video Recording</li><li>In-Body Image Stabilization</li><li>Dual Card Slots</li><li>Weather-Sealed Body</li></ul><p>Includes all original accessories plus extra battery.</p>',
                'starting_price' => 2200.00,
                'reserve_price' => 2800.00,
                'buy_now_price' => 3299.00,
                'duration' => 5,
                'condition' => 'like_new',
                'image' => 'products/canon-eos-r5.jpg',
            ],
            [
                'name' => 'Herman Miller Aeron Office Chair (Refurbished)',
                'description' => 'Professionally refurbished Herman Miller Aeron in size B. All parts replaced or cleaned. 2-year warranty included.',
                'content' => '<p>This iconic ergonomic office chair has been completely refurbished:</p><ul><li>New mesh seat and back</li><li>New armrests</li><li>New gas cylinder</li><li>All mechanisms serviced</li><li>Professional cleaning</li></ul><p>Like-new condition at fraction of retail price.</p>',
                'starting_price' => 400.00,
                'reserve_price' => 550.00,
                'buy_now_price' => 750.00,
                'duration' => 4,
                'condition' => 'refurbished',
                'image' => 'products/aeron-chair.jpg',
            ],
        ];

        foreach ($demoProducts as $productData) {
            // Create product
            $product = Product::query()->create([
                'name' => $productData['name'],
                'description' => $productData['description'],
                'content' => $productData['content'],
                'image' => $productData['image'],
                'images' => json_encode([$productData['image']]),
                'status' => 'published',
                'is_featured' => true,
                'price' => $productData['starting_price'],
                'sale_price' => null,
                'sku' => 'AUCTION-'.strtoupper(Str::random(8)),
                'quantity' => 1,
                'allow_checkout_when_out_of_stock' => false,
                'with_storehouse_management' => true,
                'stock_status' => 'in_stock',
                'created_at' => now(),
            ]);

            // Attach to category
            $product->categories()->attach($category->id);

            // Refresh product to get the slug
            $product->refresh();

            // Save auction metadata
            MetaBox::saveMetaBoxData($product, 'enable_auction', true);
            MetaBox::saveMetaBoxData($product, 'auction_starting_price', $productData['starting_price']);
            MetaBox::saveMetaBoxData($product, 'auction_reserve_price', $productData['reserve_price']);
            MetaBox::saveMetaBoxData($product, 'auction_buy_now_price', $productData['buy_now_price']);
            MetaBox::saveMetaBoxData($product, 'auction_duration', $productData['duration']);
            MetaBox::saveMetaBoxData($product, 'auction_condition', $productData['condition']);
            MetaBox::saveMetaBoxData($product, 'auction_auto_extend', true);
            MetaBox::saveMetaBoxData($product, 'auction_shipping_cost', 0);

            // Create auction record
            $auctionSlug = Str::slug($product->name).'-auction-'.time().'-'.rand(100, 999);

            Auction::query()->create([
                'name' => $product->name,
                'slug' => $auctionSlug,
                'description' => $product->description,
                'content' => $product->content,
                'image' => $product->image,
                'images' => $product->images,
                'starting_price' => $productData['starting_price'],
                'reserve_price' => $productData['reserve_price'],
                'buy_now_price' => $productData['buy_now_price'],
                'current_bid' => null,
                'min_bid_increment' => max(5, $productData['starting_price'] * 0.05),
                'start_time' => now(),
                'end_time' => now()->addDays($productData['duration']),
                'auto_extend' => true,
                'condition' => $productData['condition'],
                'location' => 'Dhaka, Bangladesh',
                'shipping_cost' => 0,
                'category_id' => $category->id,
                'product_id' => $product->id,
                'store_id' => null,
                'customer_id' => null,
                'seller_type' => 'vendor',
                'winner_id' => null,
                'status' => 'active',
                'bid_count' => 0,
                'view_count' => 0,
                'created_at' => now(),
            ]);

            $this->command->info("Created auction product: {$product->name}");
        }

        $this->command->info('Demo auction products created successfully!');
    }
}
