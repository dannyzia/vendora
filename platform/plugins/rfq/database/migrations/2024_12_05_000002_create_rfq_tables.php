<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // Main RFQ table
        Schema::create('rfqs', function (Blueprint $table) {
            $table->id();
            $table->string('reference_number', 50)->unique();
            $table->string('title', 255);
            $table->text('description')->nullable();
            
            // Buyer info
            $table->foreignId('customer_id')->constrained('ec_customers')->cascadeOnDelete();
            
            // Category
            $table->foreignId('category_id')->nullable()->constrained('ec_product_categories')->nullOnDelete();
            
            // File uploads
            $table->string('original_file')->nullable(); // Original XLS/CSV file
            $table->json('parsed_data')->nullable(); // Parsed data from file
            $table->json('ai_generated_form')->nullable(); // AI-generated form structure
            
            // Requirements
            $table->integer('quantity')->default(1);
            $table->string('quantity_unit', 50)->default('pieces');
            $table->decimal('target_price', 15, 2)->nullable();
            $table->string('currency', 3)->default('BDT');
            $table->text('specifications')->nullable();
            $table->json('custom_fields')->nullable(); // Dynamic fields from AI
            
            // Delivery
            $table->string('delivery_location')->nullable();
            $table->date('required_by')->nullable();
            $table->text('shipping_terms')->nullable();
            
            // Timing
            $table->timestamp('published_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            
            // Status: draft, published, closed, awarded, cancelled
            $table->string('status', 60)->default('draft');
            
            // Stats
            $table->unsignedInteger('quote_count')->default(0);
            $table->unsignedInteger('view_count')->default(0);
            
            // Winner
            $table->foreignId('awarded_quote_id')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['status', 'expires_at']);
            $table->index(['customer_id']);
            $table->index(['category_id']);
        });

        // Vendor Quotes table
        Schema::create('rfq_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('mp_stores')->cascadeOnDelete();
            
            // Pricing
            $table->decimal('unit_price', 15, 2);
            $table->decimal('total_price', 15, 2);
            $table->string('currency', 3)->default('BDT');
            
            // Quote details
            $table->integer('quantity_available')->nullable();
            $table->integer('lead_time_days')->nullable();
            $table->text('notes')->nullable();
            $table->json('specifications')->nullable();
            $table->json('custom_responses')->nullable(); // Responses to custom fields
            
            // Shipping
            $table->decimal('shipping_cost', 15, 2)->nullable();
            $table->string('shipping_method')->nullable();
            
            // Validity
            $table->date('valid_until')->nullable();
            
            // Attachments
            $table->json('attachments')->nullable();
            
            // Status: pending, submitted, shortlisted, accepted, rejected
            $table->string('status', 60)->default('pending');
            
            // Rating (after order completion)
            $table->decimal('rating', 2, 1)->nullable();
            $table->text('feedback')->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['rfq_id', 'status']);
            $table->index(['store_id']);
            $table->unique(['rfq_id', 'store_id']); // One quote per vendor per RFQ
        });

        // RFQ Messages (communication between buyer and vendors)
        Schema::create('rfq_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('quote_id')->nullable()->constrained('rfq_quotes')->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('ec_customers')->cascadeOnDelete();
            $table->enum('sender_type', ['buyer', 'vendor']);
            $table->text('message');
            $table->json('attachments')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
            
            $table->index(['rfq_id', 'created_at']);
        });

        // RFQ Invited Vendors (specific vendors invited to quote)
        Schema::create('rfq_invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('mp_stores')->cascadeOnDelete();
            $table->timestamp('invited_at');
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->string('status', 60)->default('pending'); // pending, viewed, quoted, declined
            $table->timestamps();
            
            $table->unique(['rfq_id', 'store_id']);
        });

        // Add foreign key for awarded_quote_id after rfq_quotes is created
        Schema::table('rfqs', function (Blueprint $table) {
            $table->foreign('awarded_quote_id')->references('id')->on('rfq_quotes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rfqs', function (Blueprint $table) {
            $table->dropForeign(['awarded_quote_id']);
        });
        Schema::dropIfExists('rfq_invitations');
        Schema::dropIfExists('rfq_messages');
        Schema::dropIfExists('rfq_quotes');
        Schema::dropIfExists('rfqs');
    }
};
