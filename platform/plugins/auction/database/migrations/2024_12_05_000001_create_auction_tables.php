<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Main auctions table
        Schema::create('auctions', function (Blueprint $table) {
            $table->id();
            $table->string('name', 255);
            $table->string('slug', 255)->unique();
            $table->text('description')->nullable();
            $table->longText('content')->nullable();
            $table->string('image')->nullable();
            $table->json('images')->nullable();
            
            // Pricing
            $table->decimal('starting_price', 15, 2);
            $table->decimal('reserve_price', 15, 2)->nullable(); // Minimum price to sell
            $table->decimal('buy_now_price', 15, 2)->nullable(); // Instant purchase price
            $table->decimal('current_bid', 15, 2)->nullable();
            $table->decimal('min_bid_increment', 15, 2)->default(1);
            
            // Timing
            $table->timestamp('start_time');
            $table->timestamp('end_time');
            $table->boolean('auto_extend')->default(true);
            $table->integer('extend_minutes')->default(10);
            
            // Seller info - can be vendor (store) or guest seller (customer)
            $table->foreignId('store_id')->nullable()->constrained('mp_stores')->nullOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('ec_customers')->nullOnDelete();
            $table->enum('seller_type', ['vendor', 'guest'])->default('vendor');
            
            // Product link (optional - can link to existing product)
            $table->foreignId('product_id')->nullable()->constrained('ec_products')->nullOnDelete();
            
            // Category
            $table->foreignId('category_id')->nullable()->constrained('ec_product_categories')->nullOnDelete();
            
            // Winner
            $table->foreignId('winner_id')->nullable()->constrained('ec_customers')->nullOnDelete();
            $table->decimal('winning_bid', 15, 2)->nullable();
            
            // Status: draft, pending, active, ended, sold, cancelled
            $table->string('status', 60)->default('draft');
            
            // Stats
            $table->unsignedInteger('bid_count')->default(0);
            $table->unsignedInteger('view_count')->default(0);
            $table->unsignedInteger('watch_count')->default(0);
            
            // Shipping & Location
            $table->string('condition', 60)->default('new'); // new, used, refurbished
            $table->string('location')->nullable();
            $table->boolean('shipping_available')->default(true);
            $table->decimal('shipping_cost', 15, 2)->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['status', 'end_time']);
            $table->index(['seller_type', 'customer_id']);
            $table->index(['store_id']);
            $table->index(['category_id']);
        });

        // Auction bids table
        Schema::create('auction_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('ec_customers')->cascadeOnDelete();
            $table->decimal('amount', 15, 2);
            $table->decimal('max_auto_bid', 15, 2)->nullable(); // For auto-bidding
            $table->boolean('is_winning')->default(false);
            $table->boolean('is_auto_bid')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
            
            $table->index(['auction_id', 'amount']);
            $table->index(['customer_id']);
        });

        // Auction watchers (users watching an auction)
        Schema::create('auction_watchers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('ec_customers')->cascadeOnDelete();
            $table->boolean('notify_outbid')->default(true);
            $table->boolean('notify_ending')->default(true);
            $table->timestamps();
            
            $table->unique(['auction_id', 'customer_id']);
        });

        // Auction questions/answers
        Schema::create('auction_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('auction_id')->constrained('auctions')->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained('ec_customers')->cascadeOnDelete();
            $table->text('question');
            $table->text('answer')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->boolean('is_public')->default(true);
            $table->timestamps();
            
            $table->index(['auction_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('auction_questions');
        Schema::dropIfExists('auction_watchers');
        Schema::dropIfExists('auction_bids');
        Schema::dropIfExists('auctions');
    }
};
