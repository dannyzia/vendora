<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        // RFQ Items - individual items from Excel upload
        Schema::create('rfq_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rfq_id')->constrained('rfqs')->cascadeOnDelete();
            
            // Item details
            $table->string('item_code', 100)->nullable();
            $table->string('item_name', 255);
            $table->text('description')->nullable();
            $table->decimal('quantity', 12, 2);
            $table->string('unit', 50)->default('pcs');
            $table->decimal('estimated_price', 15, 2)->nullable();
            $table->text('specifications')->nullable();
            
            // Status: pending, approved, rejected
            $table->string('status', 60)->default('pending');
            $table->text('rejection_reason')->nullable();
            
            // Track original row in Excel
            $table->integer('row_number');
            
            // AI correction tracking
            $table->boolean('ai_corrected')->default(false);
            $table->text('original_error')->nullable();
            $table->text('ai_changes_made')->nullable();
            $table->enum('ai_confidence', ['high', 'medium', 'low'])->nullable();
            
            $table->timestamps();
            
            // Indexes
            $table->index(['rfq_id', 'status']);
            $table->index(['item_code']);
        });

        // Add additional fields to rfqs table for Excel import
        Schema::table('rfqs', function (Blueprint $table) {
            $table->string('original_filename', 255)->nullable()->after('original_file');
            $table->string('company_name', 255)->nullable()->after('customer_id');
            $table->string('contact_person', 255)->nullable()->after('company_name');
            $table->string('contact_email', 255)->nullable()->after('contact_person');
            $table->string('contact_phone', 100)->nullable()->after('contact_email');
            $table->text('notes')->nullable()->after('shipping_terms');
        });
    }

    public function down(): void
    {
        Schema::table('rfqs', function (Blueprint $table) {
            $table->dropColumn([
                'original_filename',
                'company_name',
                'contact_person',
                'contact_email',
                'contact_phone',
                'notes'
            ]);
        });
        Schema::dropIfExists('rfq_items');
    }
};
