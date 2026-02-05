<?php

use Botble\Ecommerce\Models\Product;
use Botble\Ecommerce\Models\ProductCategory;
use Vendora\Auction\Models\Auction;

// Find some product categories
$categories = ProductCategory::query()->limit(3)->get();

if ($categories->isEmpty()) {
    echo "No categories found. Please create categories first.\n";
    exit;
}

$demoProducts = [
    [
        'name' => 'Vintage Camera - Limited Edition',
        'description' => 'Rare vintage camera from the 1970s in excellent condition. Perfect for collectors.',
        'starting_price' => 150.00,
        'reserve_price' => 200.00,
        'buy_now_price' => 350.00,
        'duration' => 7,
        'condition' => 'used',
    ],
    [
        'name' => 'Gaming Laptop - High Performance',
        'description' => 'Brand new gaming laptop with RTX 4070 graphics card, 32GB RAM, never used.',
        'starting_price' => 800.00,
        'reserve_price' => 1000.00,
        'buy_now_price' => 1500.00,
        'duration' => 5,
        'condition' => 'new',
    ],
    [
        'name' => 'Designer Handbag - Authentic',
        'description' => 'Authentic designer handbag with certificate of authenticity. Gently used.',
        'starting_price' => 200.00,
        'reserve_price' => 300.00,
        'buy_now_price' => 500.00,
        'duration' => 10,
        'condition' => 'used',
    ],
    [
        'name' => 'Smartwatch - Latest Model',
        'description' => 'Latest smartwatch model with all features. Factory sealed, never opened.',
        'starting_price' => 100.00,
        'reserve_price' => 150.00,
        'buy_now_price' => 250.00,
        'duration' => 3,
        'condition' => 'new',
    ],
    [
        'name' => 'Antique Furniture Piece',
        'description' => 'Beautiful antique wooden desk from early 1900s. Restored to pristine condition.',
        'starting_price' => 300.00,
        'reserve_price' => 450.00,
        'buy_now_price' => 750.00,
        'duration' => 14,
        'condition' => 'refurbished',
    ],
];

echo "Creating demo auction products...\n\n";

foreach ($demoProducts as $index => $productData) {
    $category = $categories->random();

    // Create product
    $product = Product::query()->create([
        'name' => $productData['name'],
        'description' => $productData['description'],
        'content' => '<p>'.$productData['description'].'</p><p>This item is being sold via auction. Place your bid to win!</p>',
        'status' => 'published',
        'sku' => 'AUCTION-'.strtoupper(uniqid()),
        'price' => $productData['starting_price'], // Use starting price as base price
        'quantity' => 1,
        'with_storehouse_management' => true,
        'stock_status' => 'in_stock',
        'is_variation' => false,
        'sale_type' => 0,
        'store_id' => 1, // Adjust based on your store
    ]);

    // Attach category
    $product->categories()->attach($category->id);

    // Save auction metadata
    $product->saveMetaData('enable_auction', true);
    $product->saveMetaData('auction_starting_price', $productData['starting_price']);
    $product->saveMetaData('auction_reserve_price', $productData['reserve_price']);
    $product->saveMetaData('auction_buy_now_price', $productData['buy_now_price']);
    $product->saveMetaData('auction_duration', $productData['duration']);
    $product->saveMetaData('auction_condition', $productData['condition']);
    $product->saveMetaData('auction_auto_extend', true);
    $product->saveMetaData('auction_shipping_cost', 10.00);
    $product->saveMetaData('auction_location', 'Dhaka, Bangladesh');

    // Create auction
    $auction = Auction::query()->create([
        'name' => $product->name,
        'slug' => $product->slug.'-auction',
        'description' => $product->description,
        'content' => $product->content,
        'starting_price' => $productData['starting_price'],
        'reserve_price' => $productData['reserve_price'],
        'buy_now_price' => $productData['buy_now_price'],
        'min_bid_increment' => max(1, $productData['starting_price'] * 0.05),
        'start_time' => now(),
        'end_time' => now()->addDays($productData['duration']),
        'auto_extend' => true,
        'condition' => $productData['condition'],
        'location' => 'Dhaka, Bangladesh',
        'shipping_cost' => 10.00,
        'shipping_available' => true,
        'category_id' => $category->id,
        'product_id' => $product->id,
        'store_id' => 1,
        'status' => 'active',
    ]);

    echo "✓ Created: {$product->name} (Auction ends in {$productData['duration']} days)\n";
    echo "  Category: {$category->name}\n";
    echo "  Starting: ৳{$productData['starting_price']} | Reserve: ৳{$productData['reserve_price']} | Buy Now: ৳{$productData['buy_now_price']}\n";
    echo "  Auction URL: /auctions/{$auction->slug}\n\n";
}

echo "\n✅ Successfully created ".count($demoProducts)." demo auction products!\n";
echo "Visit /auctions to see all auction listings.\n";
